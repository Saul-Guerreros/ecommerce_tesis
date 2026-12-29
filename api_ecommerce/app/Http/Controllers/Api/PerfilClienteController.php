<?php

namespace App\Http\Controllers\Api;

use App\Services\Imagen\OptimizadorImagen;
use App\Http\Controllers\Controller;
use App\Http\Requests\Cliente\CambiarPasswordRequest;
use App\Http\Requests\Cliente\EliminarCuentaRequest;
use App\Http\Requests\Cliente\PerfilClienteRequest;
use App\Http\Resources\Cliente\PerfilClienteResource;
use App\Models\HistorialPassword;
use App\Models\Usuario;
use App\Services\Auth\GoogleAuthService;
use App\Services\Cliente\EliminacionCuentaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

/**
 * "Mi perfil" del ecommerce: autogestión de datos personales, avatar,
 * un contacto celular, RUC y contraseña. Exclusivo para usuarios con
 * rol Cliente (ver AuthController::login_ecommerce).
 *
 * Las direcciones se gestionan aparte, en DireccionClienteController.
 */
class PerfilClienteController extends Controller
{
    /**
     * Relaciones que necesita PerfilClienteResource. Se centralizan para
     * que show() y update() no vuelvan a desincronizarse (CP-003a: update
     * seguia cargando direcciones.barrio/calle, relaciones que ya no
     * existen, y respondia 500 despues de haber guardado).
     */
    private const RELACIONES_PERFIL = [
        'persona.contactos',
        'persona.cliente.tipoCliente',
        'persona.tipoDocumento',
        'persona.direcciones.ciudad.departamento',
    ];

    public function __construct()
    {
        $this->middleware('auth:api');
    }

    /** GET /api/tienda/perfil */
    public function show(): JsonResponse
    {
        $usuario = $this->clienteAutenticado();

        $usuario->load(self::RELACIONES_PERFIL);

        return response()->json([
            'data' => new PerfilClienteResource($usuario),
        ]);
    }

    /**
     * POST /api/tienda/perfil
     * Se registra como POST (no PUT) a propósito: PHP no parsea bien el
     * body multipart/form-data (necesario para el avatar) en verbos PUT/PATCH
     * nativos. Mismo criterio que ya usa SliderController para sus imágenes.
     */
    public function update(PerfilClienteRequest $request): JsonResponse
    {
        $usuario = $this->clienteAutenticado();
        $data = $request->validated();

        DB::transaction(function () use ($usuario, $data, $request) {
            $persona = $usuario->persona;

            $persona->update([
                'per_nombr1' => $data['per_nombr1'],
                'per_nombr2' => $data['per_nombr2'] ?? null,
                'per_apell1' => $data['per_apell1'],
                'per_apell2' => $data['per_apell2'] ?? null,
                'per_fechna' => $data['per_fechna'] ?? null,
            ]);
			
		    // El documento (y su tipo) se guardan solo la primera vez, si estaba vacío.
            if (blank($persona->per_cedula) && filled($data['per_cedula'] ?? null)) {
                $persona->update([
                    'per_tpdid'  => $request->tipoDocumento()?->tpd_id ?? $persona->per_tpdid,
                    'per_cedula' => $data['per_cedula'],
                ]);
            }

            if ($request->hasFile('avatar')) {
                if ($persona->per_avatar) {
                    Storage::disk('public')->delete($persona->per_avatar);
                }
                $persona->update([
                    'per_avatar' => app(OptimizadorImagen::class)->guardar($request->file('avatar'), 'avatars'),
                ]);
            }

            if ($request->filled('celular')) {
                $persona->contactos()->updateOrCreate(
                    ['con_tipo' => 'CELULAR'],
                    ['con_valor' => $data['celular'], 'con_estado' => 1]
                );
            }

            if (array_key_exists('cli_ruc', $data)) {
                $persona->cliente?->update(['cli_ruc' => $data['cli_ruc']]);
            }

        });

        $usuario->refresh()->load(self::RELACIONES_PERFIL);

        return response()->json([
            'message' => 'Perfil actualizado correctamente.',
            'data' => new PerfilClienteResource($usuario),
        ]);
    }

    /** PATCH /api/tienda/perfil/password */
    public function actualizarPassword(CambiarPasswordRequest $request): JsonResponse
    {
        $usuario = $this->clienteAutenticado();

        if (!Hash::check($request->password_actual, $usuario->usu_passwd)) {
            return response()->json([
                'message' => 'La contraseña actual no es correcta.',
            ], 422);
        }

        HistorialPassword::create([
            'hpa_usuid'  => $usuario->usu_id,
            'hpa_pasant' => $usuario->usu_passwd,
            'hpa_iporig' => $request->ip(),
        ]);

        $usuario->update(['usu_passwd' => bcrypt($request->password_nuevo)]);

        return response()->json(['message' => 'Contraseña actualizada correctamente.']);
    }

    /**
     * GET /api/tienda/perfil/eliminacion
     * Antes de mostrar el formulario: ¿se puede eliminar ahora? ¿cómo se confirma?
     */
    public function estadoEliminacion(EliminacionCuentaService $servicio): JsonResponse
    {
        $usuario = $this->clienteAutenticado();
        $bloqueos = $servicio->bloqueos($usuario);

        return response()->json([
            'puede_eliminar' => $bloqueos === [],
            'bloqueos' => $bloqueos,
            // Cuenta vinculada a Google: puede confirmar con Google (su contraseña es aleatoria).
            'confirma_con_google' => filled($usuario->usu_gooid),
        ]);
    }

    /**
     * DELETE /api/tienda/perfil
     * Anonimiza la cuenta (ver EliminacionCuentaService) y cierra la sesión actual.
     */
    public function eliminarCuenta(
        EliminarCuentaRequest $request,
        EliminacionCuentaService $servicio,
        GoogleAuthService $google,
    ): JsonResponse {
        $usuario = $this->clienteAutenticado();

        if (! $this->reautenticado($usuario, $request, $google)) {
            return response()->json([
                'message' => $request->filled('password')
                    ? 'La contraseña no es correcta.'
                    : 'No se pudo confirmar tu identidad con Google.',
            ], 422);
        }

        $bloqueos = $servicio->bloqueos($usuario);
        if ($bloqueos !== []) {
            return response()->json([
                'message' => 'Todavía no podés eliminar tu cuenta.',
                'bloqueos' => $bloqueos,
            ], 409);
        }

        $servicio->eliminar($usuario);

        // Invalida el token actual (lista negra de JWT). Las demás sesiones
        // ya quedaron revocadas y no podrán renovarse.
        auth('api')->logout();

        return response()->json(['message' => 'Tu cuenta fue eliminada.']);
    }

    private function reautenticado(Usuario $usuario, EliminarCuentaRequest $request, GoogleAuthService $google): bool
    {
        if ($request->filled('password')) {
            return Hash::check($request->password, $usuario->usu_passwd);
        }

        if (blank($usuario->usu_gooid)) {
            return false;
        }

        $payload = $google->verificarToken((string) $request->google_credential);

        return $payload !== null && hash_equals($usuario->usu_gooid, (string) ($payload['sub'] ?? ''));
    }

    private function clienteAutenticado(): Usuario
    {
        $usuario = auth('api')->user();
        $usuario->loadMissing('rol');

        abort_if($usuario->rol?->rol_descri !== 'Cliente', 403, 'Este recurso es exclusivo para clientes.');

        return $usuario;
    }
}