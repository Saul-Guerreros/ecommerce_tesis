<?php

namespace App\Http\Controllers;

use App\Mail\ForgotPasswordMail;
use App\Mail\verifiedMail;
use App\Models\Cliente;
use App\Models\HistorialPassword;
use App\Models\IntentoSesion;
use App\Models\Persona;
use App\Models\Rol;
use App\Models\Sesion;
use App\Models\TipoCliente;
use App\Models\TipoDocumento;
use App\Models\TokenVerificacion;
use App\Models\Usuario;
use App\Services\Auth\GoogleAuthService;
use App\Services\Cliente\VinculacionCuentaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Validator;
use Tymon\JWTAuth\Exceptions\JWTException;


class AuthController extends Controller
{
    /**
     * Bloqueo TEMPORAL por contraseña incorrecta: con MAX_INTENTOS_FALLIDOS
     * fallos dentro de MINUTOS_BLOQUEO_TEMPORAL (sin un login exitoso en el
     * medio), la cuenta no acepta contraseñas hasta MINUTOS_BLOQUEO_TEMPORAL
     * después del último fallo. Se libera sola: así nadie puede dejar a un
     * cliente sin acceso solo con conocer su correo.
     *
     * Se calcula desde intento_sesion (no cambia usu_estado). El estado
     * BLOQUEADO queda solo para el bloqueo manual desde el panel.
     * Además, el middleware throttle:login limita los intentos por IP.
     */
    private const MAX_INTENTOS_FALLIDOS = 5;
    private const MINUTOS_BLOQUEO_TEMPORAL = 15;
    private const OBS_PASSWORD_INCORRECTO = 'password incorrecto';

    // Vigencia de los tokens de token_verificacion segun su tipo
    private const MINUTOS_EXPIRACION_VERIFICACION_EMAIL = 60 * 48; // 48 horas
    private const MINUTOS_EXPIRACION_RECUPERACION_PASSWORD = 15;    // 15 minutos

    /** Duración del token cuando el cliente marca "Recordarme" (30 días). */
    private const TTL_RECORDARME_MINUTOS = 60 * 24 * 30;
    public function __construct()
    {
        $this->middleware('auth:api', ['except' => [
            'register', 'login', 'login_ecommerce', 'login_google',
            'verified_auth', 'verified_email', 'verified_code', 'new_password',
        ]]);
    }

    /**
     * Registro de un nuevo cliente (ecommerce).
     * Crea persona + cliente + usuario (rol Cliente, estado INACTIVO hasta
     * verificar el correo) + contacto de tipo email, y dispara el correo
     * de verificacion.
     */
    public function register(Request $request)
    {
		
		$validator = Validator::make($request->all(), [
			'nombre1' => 'required|string|max:45',
			'nombre2' => 'nullable|string|max:45',
			'apellido1' => 'required|string|max:50',
			'apellido2' => 'nullable|string|max:50',
			'celular' => 'required|string|max:20',
			'email' => 'required|email|unique:usuario,usu_login',
			'password' => 'required|min:8',
		], [
			'email.unique' => 'Este correo ya está registrado.',
		]);

        if ($validator->fails()) {
            return response()->json($validator->errors()->toJson(), 400);
        }

        $rolCliente = Rol::where('rol_descri', 'Cliente')->first();
        $tipoDocumento = TipoDocumento::where('tpd_codigo', 'CI')->first() ?? TipoDocumento::first();
        $tipoCliente = TipoCliente::first();

        if (! $rolCliente || ! $tipoDocumento || ! $tipoCliente) {
            return response()->json([
                'message' => 'Faltan catalogos base (rol Cliente, tipo_documento o tipo_cliente). Ejecute los seeders.',
            ], 500);
        }

        // A.2: si el correo es de un cliente registrado en el mostrador (sin usuario),
        // la cuenta se crea sobre esa persona y conserva su historial de servicios.
        $vinculable = app(VinculacionCuentaService::class)->personaVinculable($request->email);

        $usuario = DB::transaction(function () use ($request, $rolCliente, $tipoDocumento, $tipoCliente, $vinculable) {
            if ($vinculable) {
                // Se respetan los datos cargados en la sucursal; solo se suma el celular si es nuevo.
                app(VinculacionCuentaService::class)->completarContacto($vinculable, 'CELULAR', $request->celular);

                return Usuario::create([
                    'usu_perid' => $vinculable->per_id,
                    'usu_rolid' => $rolCliente->rol_id,
                    'usu_login' => $request->email,
                    'usu_passwd' => bcrypt($request->password),
                    'usu_estado' => Usuario::ESTADO_INACTIVO,
                ]);
            }

            $persona = Persona::create([
                'per_tpdid' => $tipoDocumento->tpd_id,
                'per_nombr1' => $request->nombre1,
                'per_nombr2' => $request->nombre2,
                'per_apell1' => $request->apellido1,
                'per_apell2' => $request->apellido2,
                'per_estado' => 1,
            ]);

            Cliente::create([
                'cli_perid' => $persona->per_id,
                'cli_tpcid' => $tipoCliente->tpc_id,
                'cli_estado' => 1,
            ]);

            if ($request->filled('celular')) {
                $persona->contactos()->create([
                    'con_tipo' => 'CELULAR',
                    'con_valor' => $request->celular,
                    'con_estado' => 1,
                ]);
            }

            $persona->contactos()->create([
                'con_tipo' => 'EMAIL',
                'con_valor' => $request->email,
                'con_estado' => 1,
            ]);

            return Usuario::create([
                'usu_perid' => $persona->per_id,
                'usu_rolid' => $rolCliente->rol_id,
                'usu_login' => $request->email,
                'usu_passwd' => bcrypt($request->password),
                'usu_estado' => Usuario::ESTADO_INACTIVO,
            ]);
        });

        $codigo = $this->generarTokenVerificacion($usuario, TokenVerificacion::TIPO_VERIFICACION_EMAIL, self::MINUTOS_EXPIRACION_VERIFICACION_EMAIL);

        // En cola: el envío SMTP (~4 s) no bloquea la respuesta del registro.
        // Requiere QUEUE_CONNECTION=database (lo procesa el contenedor "worker").
        Mail::to($usuario->usu_login)->queue(new verifiedMail($usuario, $codigo));

        return response()->json($usuario->load('persona'), 201);
    }

    /**
     * Confirma el correo de un usuario recien registrado a partir del
     * token enviado por email (token_verificacion, tipo verificacion_email)
     * e inicia la sesión: el link es de un solo uso y vence a las 48 h, así
     * que prueba la posesión del correo igual que la contraseña.
     */
    public function verified_auth(Request $request)
    {
        $usuario = DB::transaction(function () use ($request) {
            $tokenRow = $this->buscarTokenValido($request->code_user, TokenVerificacion::TIPO_VERIFICACION_EMAIL, bloquear: true);

            if (! $tokenRow) {
                return null;
            }

            $tokenRow->update(['tkv_usado' => 1]);
            $usuario = $tokenRow->usuario;

            // Una cuenta bloqueada no se reactiva por verificar el correo.
            if ($usuario->usu_estado !== Usuario::ESTADO_BLOQUEADO) {
                $usuario->update(['usu_estado' => Usuario::ESTADO_ACTIVO]);
            }

            return $usuario;
        });

        if (! $usuario) {
            return response()->json([
                'error' => 'El enlace de verificación no es válido, ya fue usado o venció.',
                'codigo' => 'ENLACE_INVALIDO',
            ], 422);
        }

        if ($usuario->usu_estado === Usuario::ESTADO_BLOQUEADO) {
            return $this->rechazarLogin('CUENTA_BLOQUEADA', 'Cuenta bloqueada. Contactá al administrador.', 423);
        }

        $this->registrarIntento($usuario->usu_id, $usuario->usu_login, true, 'login por verificacion de correo', $request);

        $token = auth('api')->login($usuario);

        return $this->respondWithToken($token, $usuario, $request);
    }

    /**
     * Paso 1 de recuperacion de contrasena: genera un codigo de un solo uso
     * y lo envia por correo (token_verificacion, tipo recuperacion_password).
     */
    public function verified_email(Request $request)
    {
        $usuario = Usuario::where('usu_login', $request->email)->first();

        if (! $usuario) {
            return response()->json(['message' => 403]);
        }

        $codigo = $this->generarTokenVerificacion($usuario, TokenVerificacion::TIPO_RECUPERACION_PASSWORD, self::MINUTOS_EXPIRACION_RECUPERACION_PASSWORD);

        // En cola (worker): el SMTP no demora la respuesta, igual que el registro.
        Mail::to($usuario->usu_login)->queue(new ForgotPasswordMail($usuario, $codigo));

        return response()->json(['message' => 200]);
    }

    /**
     * Paso 2: valida el codigo recibido por correo antes de dejar poner una
     * contrasena nueva.
     */
    public function verified_code(Request $request)
    {
        $tokenRow = $this->buscarTokenRecuperacion($request);

        return response()->json(['message' => $tokenRow ? 200 : 403]);
    }

    /**
     * Paso 3: aplica la nueva contrasena. No se valida contra el historial
     * (historial_password se usa solo como registro/auditoria).
     */
    public function new_password(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email',
            'code' => 'required',
            'new_password' => 'required|min:8',
        ]);

        if ($validator->fails()) {
            return response()->json($validator->errors()->toJson(), 400);
        }

        $tokenRow = $this->buscarTokenRecuperacion($request);

        if (! $tokenRow) {
            return response()->json(['message' => 403]);
        }

        $usuario = $tokenRow->usuario;

        HistorialPassword::create([
            'hpa_usuid' => $usuario->usu_id,
            'hpa_pasant' => $usuario->usu_passwd,
            'hpa_iporig' => $request->ip(),
        ]);

        $usuario->update(['usu_passwd' => bcrypt($request->new_password)]);
        $tokenRow->update(['tkv_usado' => 1]);

        // Quien recuperó la contraseña demostró ser el dueño del correo: este
        // intento exitoso corta la racha de fallos y libera el bloqueo temporal.
        $this->registrarIntento($usuario->usu_id, $usuario->usu_login, true, 'contraseña restablecida', $request);

        return response()->json(['message' => 200]);
    }

    /**
     * Login del panel administrativo (CoreUI). Puede entrar el Administrador y
     * cualquier rol activo que tenga el permiso "dashboard.ver" (Acceso al panel,
     * se asigna en la pantalla Permisos). Cliente nunca.
     */
    public function login(Request $request)
    {
        return $this->intentarLogin($request, null, exigirActivo: false);
    }

    /**
     * Login del ecommerce. Solo rol Cliente, y exige que el correo ya haya
     * sido verificado (usu_estado = ACTIVO).
     */
    public function login_ecommerce(Request $request)
    {
        return $this->intentarLogin($request, ['Cliente'], exigirActivo: true);
    }

    
    /**
     * Login/registro del ecommerce con cuenta de Google.
     * Recibe el ID token (credential) que entrega Google Identity Services.
     */
    public function login_google(Request $request, GoogleAuthService $google)
    {
        $validator = Validator::make($request->all(), [
            'credential' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json($validator->errors(), 422);
        }

        $payload = $google->verificarToken($request->credential);

        if (! $payload) {
            $this->registrarIntento(null, 'google', false, 'token de Google invalido', $request);
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $usuario = $google->obtenerOCrearCliente($payload);

        if ($usuario->usu_estado === Usuario::ESTADO_BLOQUEADO) {
            $this->registrarIntento($usuario->usu_id, $usuario->usu_login, false, 'cuenta bloqueada (google)', $request);
            return response()->json(['error' => 'Cuenta bloqueada. Contacte al administrador.'], 423);
        }

        if ($usuario->rol?->rol_descri !== 'Cliente') {
            $this->registrarIntento($usuario->usu_id, $usuario->usu_login, false, 'rol no autorizado (google)', $request);
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $this->registrarIntento($usuario->usu_id, $usuario->usu_login, true, 'login con Google', $request);

        $token = auth('api')->login($usuario);

        return $this->respondWithToken($token, $usuario, $request);
    }

    private function intentarLogin(Request $request, ?array $rolesPermitidos, bool $exigirActivo)
    {
        $login = (string) $request->email;
        $password = (string) $request->password;
        $mensajeCredenciales = 'Correo o contraseña incorrectos.';

        $usuario = Usuario::where('usu_login', $login)->first();

        // 1. Usuario inexistente: mismo mensaje que contraseña incorrecta.
        if (! $usuario) {
            $this->registrarIntento(null, $login, false, 'usuario no encontrado', $request);
            return $this->rechazarLogin('CREDENCIALES_INVALIDAS', $mensajeCredenciales, 401, 'usuario no encontrado');
        }

        // 2. Bloqueada: se informa antes de verificar la contraseña para que el
        //    bloqueo no pueda usarse para seguir adivinándola.
        if ($usuario->usu_estado === Usuario::ESTADO_BLOQUEADO) {
            $this->registrarIntento($usuario->usu_id, $login, false, 'cuenta bloqueada', $request);
            return $this->rechazarLogin('CUENTA_BLOQUEADA', 'Cuenta bloqueada. Contactá al administrador.', 423);
        }

        // 2b. Bloqueo temporal: mientras dure, la contraseña ni se verifica,
        //     así el bloqueo no sirve para seguir adivinándola.
        $segundosBloqueo = $this->segundosBloqueoTemporal($usuario->usu_id);
        if ($segundosBloqueo > 0) {
            $this->registrarIntento($usuario->usu_id, $login, false, 'bloqueo temporal', $request);
            return $this->rechazarPorBloqueoTemporal($segundosBloqueo);
        }

        // 3. Contraseña ANTES que el rol: así "sin acceso" solo lo ve quien la conoce.
        if (! Hash::check($password, $usuario->usu_passwd)) {
            $this->registrarIntento($usuario->usu_id, $login, false, self::OBS_PASSWORD_INCORRECTO, $request);

            $segundosBloqueo = $this->segundosBloqueoTemporal($usuario->usu_id);
            if ($segundosBloqueo > 0) {
                return $this->rechazarPorBloqueoTemporal($segundosBloqueo);
            }

            return $this->rechazarLogin('CREDENCIALES_INVALIDAS', $mensajeCredenciales, 401, 'contraseña incorrecta');
        }

               // 4. Rol: credenciales correctas, pero sin permiso para este sistema.
        //    $rolesPermitidos === null => login del panel: se decide por el permiso "dashboard.ver".
        $autorizado = $rolesPermitidos === null
            ? ($usuario->rol?->tieneAccesoPanel() ?? false)
            : in_array($usuario->rol?->rol_descri, $rolesPermitidos, true);

        if (! $autorizado) {
            $this->registrarIntento($usuario->usu_id, $login, false, 'rol no autorizado para este acceso', $request);
            return $this->rechazarLogin(
                'SIN_ACCESO',
                'Tu cuenta no tiene acceso a este sistema.',
                401,
                'rol "' . ($usuario->rol?->rol_descri ?? 'sin rol') . '" no permitido; '
                    . ($rolesPermitidos === null
                        ? 'se espera un rol con acceso al panel (dashboard.ver)'
                        : 'se espera: ' . implode(', ', $rolesPermitidos))
            );
        }

        // 5. Correo sin verificar (solo tienda).
        if ($exigirActivo && $usuario->usu_estado !== Usuario::ESTADO_ACTIVO) {
            $this->registrarIntento($usuario->usu_id, $login, false, 'correo no verificado', $request);
            return $this->rechazarLogin(
                'CORREO_NO_VERIFICADO',
                'Verificá tu correo antes de ingresar. Revisá tu bandeja de entrada o spam.',
                401
            );
        }

        $this->registrarIntento($usuario->usu_id, $login, true, null, $request);

        // "Recordarme": token de larga duración. Sin marcar: JWT_TTL normal.
        if ($request->boolean('remember')) {
            auth('api')->setTTL(self::TTL_RECORDARME_MINUTOS);
        }

        $token = auth('api')->login($usuario);

        return $this->respondWithToken($token, $usuario, $request);
    }

    public function me()
    {
        $usuario = auth('api')->user()->load(['persona', 'rol']);

        return response()->json([
            'usuario_id' => $usuario->usu_id,
            'email' => $usuario->usu_login,
            'estado' => $usuario->usu_estado,
            'full_name' => $usuario->persona?->nombre_completo,
            'avatar_url' => $usuario->persona?->per_avatar? rtrim(config('app.url'), '/') . '/storage/' . $usuario->persona->per_avatar: null,
            'persona' => $usuario->persona,
            'rol' => $usuario->rol?->rol_descri,
            'permisos' => $usuario->rol ? $usuario->rol->permisos()->pluck('prm_descri') : [],
        ]);
    }

    public function logout(Request $request)
    {
        $token = $request->bearerToken();

        // Se revoca por el hash del token aunque esté vencido:
        // así una sesión cerrada nunca más puede renovarse.
        if ($token) {
            Sesion::where('ses_tokhas', hash('sha256', $token))->update(['ses_revoca' => 1]);
        }

        try {
            auth('api')->logout();
        } catch (JWTException $e) {
            // Token vencido o inválido: la sesión igual quedó revocada arriba.
        }

        return response()->json(['message' => 'Sesión cerrada']);
    }

       public function refresh(Request $request)
    {
        $tokenAnterior = $request->bearerToken();

        if (! $tokenAnterior) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        // Una sesión cerrada (logout) o ya renovada no puede volver a renovarse.
        $sesion = Sesion::where('ses_tokhas', hash('sha256', $tokenAnterior))->first();

        if (! $sesion || $sesion->ses_revoca) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        try {
            // Acepta tokens vencidos mientras no se supere JWT_REFRESH_TTL,
            // contado desde el login original: es el límite absoluto de la sesión.
            $tokenNuevo = auth('api')->setToken($tokenAnterior)->refresh();
        } catch (JWTException $e) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        // Con el token vencido, auth()->user() devuelve null:
        // el usuario se obtiene a partir del token NUEVO.
        $usuario = auth('api')->setToken($tokenNuevo)->user();

        // Si lo bloquearon durante la sesión, no se le renueva.
        if (! $usuario || $usuario->usu_estado === Usuario::ESTADO_BLOQUEADO) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $sesion->ses_revoca = 1;
        $sesion->save();

        return $this->respondWithToken($tokenNuevo, $usuario, $request);
    }

    protected function respondWithToken(string $token, Usuario $usuario, Request $request)
    {
        $ttlSegundos = auth('api')->factory()->getTTL() * 60;

        Sesion::create([
            'ses_usuid' => $usuario->usu_id,
            'ses_tokhas' => hash('sha256', $token),
            'ses_iporig' => $request->ip(),
            'ses_userag' => substr((string) $request->userAgent(), 0, 255),
            'ses_fecexp' => now()->addSeconds($ttlSegundos),
            'ses_revoca' => 0,
        ]);

        $usuario->loadMissing(['persona', 'rol']);

        return response()->json([
            'access_token' => $token,
            'token_type' => 'bearer',
            'expires_in' => $ttlSegundos,
            'user' => [
                'full_name' => $usuario->persona?->nombre_completo,
                'avatar_url' => $usuario->persona?->per_avatar? rtrim(config('app.url'), '/') . '/storage/' . $usuario->persona->per_avatar: null,
                'email' => $usuario->usu_login,
                'rol' => $usuario->rol?->rol_descri,
                'permisos' => $usuario->rol ? $usuario->rol->permisos()->pluck('prm_descri') : [],
            ],
        ]);
    }

    // ----- Helpers privados -----

    private function registrarIntento(?int $usuId, string $loginIntentado, bool $exito, ?string $obs, Request $request): void
    {
        IntentoSesion::create([
            'ise_usuid' => $usuId,
            'ise_logusa' => $loginIntentado,
            'ise_result' => $exito ? 1 : 0,
            'ise_obs' => $obs,
            'ise_iporig' => $request->ip(),
            'ise_userag' => substr((string) $request->userAgent(), 0, 255),
        ]);
    }

    /**
     * Segundos que faltan para que termine el bloqueo temporal (0 = sin bloqueo).
     *
     * Cuenta las contraseñas incorrectas de los últimos MINUTOS_BLOQUEO_TEMPORAL
     * posteriores al último login exitoso. Las fechas se comparan en SQL
     * (LOCALTIMESTAMP), igual que las escribe el default de ise_creado, para
     * no depender de la zona horaria de PHP.
     */
    private function segundosBloqueoTemporal(int $usuId): int
    {
        $minutos = self::MINUTOS_BLOQUEO_TEMPORAL;

        $fila = IntentoSesion::query()
            ->where('ise_usuid', $usuId)
            ->where('ise_result', 0)
            ->where('ise_obs', self::OBS_PASSWORD_INCORRECTO)
            ->whereRaw("ise_creado >= LOCALTIMESTAMP - make_interval(mins => ?)", [$minutos])
            ->where('ise_id', '>', function ($q) use ($usuId) {
                $q->from('intento_sesion')
                    ->selectRaw('COALESCE(MAX(ise_id), 0)')
                    ->where('ise_usuid', $usuId)
                    ->where('ise_result', 1);
            })
            ->selectRaw('COUNT(*) AS fallos')
            ->selectRaw("FLOOR(EXTRACT(EPOCH FROM (MAX(ise_creado) + make_interval(mins => ?) - LOCALTIMESTAMP))) AS restante", [$minutos])
            ->toBase()
            ->first();

        if (! $fila || (int) $fila->fallos < self::MAX_INTENTOS_FALLIDOS) {
            return 0;
        }

        return max(0, (int) $fila->restante);
    }

    private function rechazarPorBloqueoTemporal(int $segundos)
    {
        $minutos = max(1, (int) ceil($segundos / 60));

        return $this->rechazarLogin(
            'CUENTA_BLOQUEADA_TEMPORAL',
            "Demasiados intentos fallidos. Por seguridad, esperá {$minutos} minuto(s) o recuperá tu contraseña.",
            423
        )->header('Retry-After', (string) $segundos);
    }

    /**
     * Genera un token_verificacion, retornando el codigo en claro (el que se
     * envia por correo). En base de datos solo se guarda el hash (sha256).
     */
    private function generarTokenVerificacion(Usuario $usuario, string $tipo, int $minutosExpiracion): string
    {
        $codigo = $tipo === TokenVerificacion::TIPO_RECUPERACION_PASSWORD
            ? (string) random_int(100000, 999999) // codigo corto para tipear a mano
            : Str::random(40); // token largo tipo link, para el correo de verificacion

        TokenVerificacion::create([
            'tkv_usuid' => $usuario->usu_id,
            'tkv_tipo' => $tipo,
            'tkv_tokhas' => hash('sha256', $codigo),
            'tkv_fecexp' => now()->addMinutes($minutosExpiracion),
            'tkv_usado' => 0,
        ]);

        return $codigo;
    }

    /**
     * El código de recuperación tiene 6 dígitos: se busca SOLO entre los del
     * usuario del correo indicado. Sin el correo, un atacante podría probar
     * códigos al azar contra los tokens vigentes de todos los usuarios.
     */
    private function buscarTokenRecuperacion(Request $request): ?TokenVerificacion
    {
        $usuario = $request->filled('email')
            ? Usuario::where('usu_login', (string) $request->input('email'))->first()
            : null;

        if (! $usuario) {
            return null;
        }

        return $this->buscarTokenValido(
            (string) $request->input('code'),
            TokenVerificacion::TIPO_RECUPERACION_PASSWORD,
            usuId: $usuario->usu_id
        );
    }

    /**
     * @param  bool  $bloquear  SELECT ... FOR UPDATE (dentro de una transacción):
     *                          evita que dos clics simultáneos usen el mismo token.
     */
    private function buscarTokenValido(?string $codigo, string $tipo, bool $bloquear = false, ?int $usuId = null): ?TokenVerificacion
    {
        if (! $codigo) {
            return null;
        }

        return TokenVerificacion::where('tkv_tokhas', hash('sha256', $codigo))
            ->where('tkv_tipo', $tipo)
            ->when($usuId !== null, fn ($q) => $q->where('tkv_usuid', $usuId))
            ->where('tkv_usado', 0)
            ->where('tkv_fecexp', '>', now())
            ->when($bloquear, fn ($q) => $q->lockForUpdate())
            ->first();
    }

        /**
     * Respuesta de login rechazado.
     * - "codigo": para que el frontend elija el mensaje sin depender del texto.
     * - "detalle": motivo exacto, SOLO con APP_DEBUG=true (desarrollo).
     *   En producción nunca se revela si el usuario existe (evita la enumeración).
     */
    private function rechazarLogin(string $codigo, string $mensaje, int $status, ?string $motivoInterno = null)
    {
        $respuesta = ['error' => $mensaje, 'codigo' => $codigo];

        if (config('app.debug') && $motivoInterno) {
            $respuesta['detalle'] = $motivoInterno;
        }

        return response()->json($respuesta, $status);
    }

}