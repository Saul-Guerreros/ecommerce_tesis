<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to the "home" route for your application.
     *
     * Typically, users are redirected here after authentication.
     *
     * @var string
     */
    public const HOME = '/home';

    /**
     * Define your route model bindings, pattern filters, and other route configuration.
     */
    public function boot(): void
    {
        $this->configureRateLimiting();

        $this->routes(function () {
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
                ->group(base_path('routes/web.php'));
        });
        
        // Login (panel, tienda y Google): frena la fuerza bruta antes de que
        // llegue a la base. Por correo+IP (un atacante contra una cuenta) y
        // por IP sola (un atacante probando muchas cuentas).
        RateLimiter::for('login', function (Request $request) {
            $login = mb_strtolower(trim((string) $request->input('email')));

            return [
                Limit::perMinute(5)->by('login:cuenta:' . $login . '|' . $request->ip())
                    ->response(self::respuestaDemasiadosIntentos(...)),
                Limit::perMinute(20)->by('login:ip:' . $request->ip())
                    ->response(self::respuestaDemasiadosIntentos(...)),
            ];
        });

        // Recuperación de contraseña: el código es de 6 dígitos, así que sin
        // un límite estricto se puede adivinar por fuerza bruta. También evita
        // usar el formulario para enviar correos masivos.
        RateLimiter::for('recuperacion', function (Request $request) {
            return [
                Limit::perMinute(5)->by('recuperacion:min:' . $request->ip())
                    ->response(self::respuestaDemasiadosIntentos(...)),
                Limit::perHour(30)->by('recuperacion:hora:' . $request->ip())
                    ->response(self::respuestaDemasiadosIntentos(...)),
            ];
        });

        // Registro: cada alta envía un correo.
        RateLimiter::for('registro', function (Request $request) {
            return Limit::perHour(10)->by('registro:' . $request->ip())
                ->response(self::respuestaDemasiadosIntentos(...));
        });

        // ChatBot: cada mensaje dispara varias llamadas a Gemini (costo real).
        RateLimiter::for('chat', function (Request $request) {
            $quien = auth('api')->id() ?: $request->ip();
            $responder = fn () => response()->json([
                'message' => 'Enviaste muchos mensajes seguidos. Esperá un momento e intentá de nuevo.',
            ], 429);

            return [
                Limit::perMinute(15)->by("chat:min:{$quien}")->response($responder),
                Limit::perDay(200)->by("chat:dia:{$request->ip()}")->response($responder),
            ];
        });
    }

    /**
     * Configure the rate limiters for the application.
     */
    /**
     * Respuesta 429 con el mismo formato que los rechazos de AuthController
     * ("error" + "codigo") y "message" para las pantallas que leen ese campo.
     */
    private static function respuestaDemasiadosIntentos(Request $request, array $headers)
    {
        $segundos = (int) ($headers['Retry-After'] ?? 60);
        $mensaje = 'Demasiados intentos. Esperá ' . max(1, (int) ceil($segundos / 60)) . ' minuto(s) e intentá de nuevo.';

        return response()->json([
            'error' => $mensaje,
            'message' => $mensaje,
            'codigo' => 'DEMASIADOS_INTENTOS',
        ], 429, $headers);
    }

    protected function configureRateLimiting(): void
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });
    }
}
