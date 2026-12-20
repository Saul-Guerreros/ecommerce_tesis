<?php

namespace App\Services\Cliente;

use App\Models\Catalogo\Resena;
use App\Models\Usuario;
use App\Services\Catalogo\ResenaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Eliminación de la cuenta por pedido del propio cliente (derecho de supresión).
 *
 * No se borran filas: pedidos, ventas, cuotas, créditos y servicios dependen
 * del cliente y deben conservarse por obligación tributaria/contable. Por eso:
 *  - Se ANONIMIZA la persona (nombre genérico, sin C.I., fecha de nacimiento ni avatar).
 *  - Se BORRAN los datos que no hace falta conservar: contactos, datos fiscales
 *    guardados, carrito, favoritos, borradores, reseñas, conversaciones del chat,
 *    tokens e historial de contraseñas.
 *  - Las direcciones usadas en pedidos/servicios no pueden borrarse (FK RESTRICT):
 *    se vacían y se desactivan.
 *  - Las facturas (venta_cab) y las entregas (pedido_entrega) guardan su propia copia
 *    de los datos del momento de la compra: no se tocan (conservación legal).
 *  - El correo queda libre: la persona puede volver a registrarse cuando quiera.
 *
 * Se bloquea si hay obligaciones abiertas (pedidos en curso, cuotas impagas,
 * servicios técnicos o solicitudes de crédito en trámite).
 */
class EliminacionCuentaService
{
    public const ESTADOS_PEDIDO_ABIERTOS = ['PENDIENTE_PEDIDO', 'EN_PREPARACION', 'LISTO'];
    public const ESTADOS_SERVICIO_CERRADOS = ['ENTREGADA', 'CANCELADA'];
    public const ESTADOS_CREDITO_ABIERTOS = ['PENDIENTE', 'EN_REVISION', 'APROBADA'];

    public function __construct(private ResenaService $resenas)
    {
    }

    /**
     * Motivos que impiden eliminar la cuenta ahora (lista vacía: se puede).
     *
     * @return string[]
     */
    public function bloqueos(Usuario $usuario): array
    {
        $persona = $usuario->persona;
        $cliId = $persona?->cliente?->cli_id;
        $motivos = [];

        if ($persona?->funcionario()->exists()) {
            $motivos[] = 'La cuenta pertenece a un funcionario: la baja la gestiona un administrador.';
        }

        if (! $cliId) {
            return $motivos;
        }

        $pedidos = DB::table('pedido')
            ->join('estado_pedido', 'est_id', '=', 'ped_estid')
            ->where('ped_cliid', $cliId)
            ->whereIn('est_codigo', self::ESTADOS_PEDIDO_ABIERTOS)
            ->count();
        if ($pedidos > 0) {
            $motivos[] = "Tenés {$pedidos} pedido(s) en curso. Esperá a que se entreguen o cancelalos.";
        }

        $cuotas = DB::table('cta_cobrar')
            ->join('venta_cab', 'ven_id', '=', 'cco_venid')
            ->where('ven_cliid', $cliId)
            ->where('cco_estado', 'PENDIENTE')
            ->count();
        if ($cuotas > 0) {
            $motivos[] = "Tenés {$cuotas} cuota(s) pendiente(s) de pago.";
        }

        $servicios = DB::table('solicitud_servicio')
            ->join('estado_servicio', 'ets_id', '=', 'sse_etsid')
            ->where('sse_cliid', $cliId)
            ->whereNotIn('ets_codigo', self::ESTADOS_SERVICIO_CERRADOS)
            ->count();
        if ($servicios > 0) {
            $motivos[] = "Tenés {$servicios} servicio(s) técnico(s) en curso.";
        }

        $creditos = DB::table('solicitud_credito')
            ->join('estado_solicitud', 'esc_id', '=', 'scr_escid')
            ->where('scr_cliid', $cliId)
            ->whereIn('esc_codigo', self::ESTADOS_CREDITO_ABIERTOS)
            ->count();
        if ($creditos > 0) {
            $motivos[] = "Tenés {$creditos} solicitud(es) de crédito en trámite.";
        }

        return $motivos;
    }

    /** Anonimiza la cuenta. Llamar solo si bloqueos() está vacío. */
    public function eliminar(Usuario $usuario): void
    {
        $persona = $usuario->persona;
        $cliente = $persona->cliente;
        $usuId = $usuario->usu_id;
        $loginAnonimo = "eliminado.{$usuId}@cuenta-eliminada.invalid";
        $avatar = $persona->per_avatar;

        DB::transaction(function () use ($usuario, $persona, $cliente, $usuId, $loginAnonimo) {
            // Reseñas: se borran con el servicio para recalcular el promedio del producto.
            if ($cliente) {
                Resena::where('res_cliid', $cliente->cli_id)->get()
                    ->each(fn (Resena $r) => $this->resenas->eliminar($r));
            }

            // Datos que no hace falta conservar.
            $persona->contactos()->delete();
            DB::table('dato_fiscal')->where('dfi_perid', $persona->per_id)->delete();
            DB::table('vinculacion_cuenta')->where('vin_perid', $persona->per_id)->delete();
            DB::table('carrito')->where('car_idusu', $usuId)->delete();
            DB::table('favorito')->where('fav_idusu', $usuId)->delete();
            DB::table('pedido_temporal')->where('ptm_usuid', $usuId)->delete();
            DB::table('solicitud_temporal')->where('stm_usuid', $usuId)->delete();
            DB::table('chat_conversacion')->where('usu_id', $usuId)->delete(); // mensajes: ON DELETE CASCADE
            DB::table('token_verificacion')->where('tkv_usuid', $usuId)->delete();
            DB::table('historial_password')->where('hpa_usuid', $usuId)->delete();

            // Direcciones: referenciadas por pedidos/servicios (RESTRICT) => se vacían.
            DB::table('direccion')->where('dir_perid', $persona->per_id)->update([
                'dir_alias' => 'Eliminada',
                'dir_calle' => '',
                'dir_barrio' => '',
                'dir_nrocasa' => null,
                'dir_referencia' => null,
                'dir_celular' => null,
                'dir_telef' => null,
                'dir_predet' => 0,
                'dir_estado' => 0,
            ]);

            // Comportamiento en la tienda: queda como estadística anónima.
            DB::table('busqueda')->where('bus_usuid', $usuId)->update(['bus_usuid' => null, 'bus_visita' => null]);
            DB::table('vista_producto')->where('vpr_usuid', $usuId)->update(['vpr_usuid' => null, 'vpr_visita' => null]);

            // Sesiones y registro de accesos: se revocan y se quitan IP / navegador.
            DB::table('sesion')->where('ses_usuid', $usuId)
                ->update(['ses_revoca' => 1, 'ses_iporig' => null, 'ses_userag' => null]);
            DB::table('intento_sesion')->where('ise_usuid', $usuId)
                ->update(['ise_logusa' => $loginAnonimo, 'ise_iporig' => null, 'ise_userag' => null]);

            $persona->update([
                'per_nombr1' => 'Cuenta',
                'per_nombr2' => null,
                'per_apell1' => 'eliminada',
                'per_apell2' => null,
                'per_cedula' => null,
                'per_estciv' => null,
                'per_fechna' => null,
                'per_avatar' => null,
                'per_estado' => 0,
            ]);

            $cliente?->update(['cli_ruc' => null, 'cli_estado' => 0]);

            $usuario->update([
                'usu_login' => $loginAnonimo,
                'usu_passwd' => bcrypt(Str::random(64)),
                'usu_gooid' => null,
                'usu_estado' => Usuario::ESTADO_ELIMINADO,
            ]);
        });

        // Fuera de la transacción: un archivo borrado no se puede "deshacer".
        if ($avatar) {
            Storage::disk('public')->delete($avatar);
        }
    }
}
