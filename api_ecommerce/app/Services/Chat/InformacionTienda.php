<?php

namespace App\Services\Chat;

use App\Models\Carrito\ConfiguracionCuota;
use App\Models\Chat\FaqTienda;
use App\Models\Configuracion\{ConfiguracionEnvio, DatosContacto};
use App\Models\Pedido\MetodoPago;

/**
 * Datos de la tienda que el asistente puede afirmar (CP-041a / CP-042a).
 *
 * Antes salían solo de faq_tienda, cargada a mano por seeder: los textos
 * "[COMPLETAR: …]" llegaban tal cual al cliente y los medios de pago no
 * reflejaban lo habilitado (faltaba el cheque). Ahora cada dato sale de su
 * configuración real:
 *   - contacto      → Configuración › Datos de contacto (datos_contacto)
 *   - medios de pago → metodo_pago activos
 *   - cuotas        → configuracion_cuota (planes por producto)
 *   - envío         → configuracion_envio
 * y la FAQ aporta solo lo que no esté cubierto, descartando las respuestas
 * que todavía son plantillas sin completar.
 */
class InformacionTienda
{
    /** Temas de la FAQ que se reemplazan por datos de configuración. */
    private const TEMAS_CONFIGURADOS = ['pagos', 'contacto'];

    /** Líneas "- pregunta respuesta" para el system prompt. */
    public function lineas(): array
    {
        $lineas = [];

        if ($contacto = $this->contacto()) {
            $lineas[] = '- Contacto y ubicación: ' . implode(' · ', $contacto);
        }

        $lineas[] = '- ¿Qué formas de pago aceptan? ' . $this->mediosDePago();
        $lineas[] = '- ¿Se puede comprar en cuotas? ' . $this->cuotas();

        if ($envio = $this->envio()) {
            $lineas[] = '- Costo de envío: ' . $envio;
        }

        foreach ($this->faqVigente() as $faq) {
            $lineas[] = "- {$faq->fqt_pregunta} " . $this->sinCorchetes($faq->fqt_respuesta);
        }

        return $lineas;
    }

    /** Datos de contacto reales (sin plantillas). Vacío si no se cargaron. */
    public function contacto(): array
    {
        $d = DatosContacto::query()->first();
        $datos = [];

        if ($d) {
            $direccion = trim(implode(', ', array_filter([$d->dco_direccion, $d->dco_referencia])));
            $datos = array_filter([
                $direccion ? "Dirección: {$direccion}" : null,
                $d->dco_telefono ? "Teléfono: {$d->dco_telefono}" : null,
                $d->dco_whatsapp ? "WhatsApp: {$d->dco_whatsapp}" : null,
                $d->dco_email ? "Correo: {$d->dco_email}" : null,
                $d->dco_horario ? "Horario: {$d->dco_horario}" : null,
            ]);
        }

        return array_values(array_filter($datos, fn ($v) => ! $this->esPlantilla($v)));
    }

    /** Contacto + horario/retiro de la FAQ, para la derivación a una persona. */
    public function contactoParaDerivar(): array
    {
        $faq = FaqTienda::activas()
            ->whereIn('fqt_tema', ['contacto', 'horarios', 'retiro'])
            ->pluck('fqt_respuesta')
            ->reject(fn ($r) => $this->esPlantilla($r))
            ->map(fn ($r) => $this->sinCorchetes($r))
            ->all();

        $datos = array_merge($this->contacto(), $faq);

        return $datos ?: ['Podés escribirnos desde la sección Contacto de la tienda.'];
    }

    private function mediosDePago(): string
    {
        $metodos = MetodoPago::activos()->orderBy('mpa_id')->get()
            ->map(fn (MetodoPago $m) => $m->mpa_codigo === 'CONTRAENTREGA' ? 'Efectivo contra entrega' : $m->mpa_descri)
            ->all();

        if (! $metodos) {
            return 'No hay medios de pago habilitados en este momento.';
        }

        $ultimo = array_pop($metodos);
        $texto  = $metodos ? implode(', ', $metodos) . " y {$ultimo}" : $ultimo;

        return "{$texto}. Estos son todos los medios habilitados.";
    }

    private function cuotas(): string
    {
        $planes = ConfiguracionCuota::activas()
            ->selectRaw('MIN(cfc_cantidad) AS min_c, MAX(cfc_cantidad) AS max_c, MIN(cfc_recargo_pct) AS min_r, MAX(cfc_recargo_pct) AS max_r, COUNT(DISTINCT cfc_prdid) AS productos')
            ->first();

        $base = 'Los planes de cuotas son propios de cada producto: cada uno define la cantidad de '
            . 'cuotas y un recargo porcentual sobre el precio contado (cuota = precio con recargo / '
            . 'cantidad de cuotas). Se ven en la ficha del producto y la herramienta ver_producto '
            . 'devuelve sus montos exactos. Para comprar en cuotas el cliente agrega el producto '
            . 'al carrito y elige "Solicitar crédito" (requiere iniciar sesión); la tienda evalúa '
            . 'la solicitud y le envía una oferta que puede aceptar desde "Mis solicitudes de crédito".';

        if (! $planes || (int) $planes->productos === 0) {
            return $base . ' Actualmente ningún producto tiene planes de cuotas habilitados.';
        }

        $rangoCuotas = $planes->min_c == $planes->max_c
            ? "{$planes->min_c} cuotas"
            : "entre {$planes->min_c} y {$planes->max_c} cuotas";
        $rangoRecargo = (float) $planes->min_r == (float) $planes->max_r
            ? $this->pct($planes->min_r)
            : 'del ' . $this->pct($planes->min_r) . ' al ' . $this->pct($planes->max_r);

        return $base . " Hoy hay {$planes->productos} producto(s) con planes de {$rangoCuotas}, con recargo {$rangoRecargo}.";
    }

    private function envio(): ?string
    {
        $cfg = ConfiguracionEnvio::query()->first();

        if (! $cfg) {
            return null;
        }

        $gs = fn ($m) => 'Gs. ' . number_format((float) $m, 0, ',', '.');
        $texto = match ($cfg->cfe_modo) {
            ConfiguracionEnvio::MODO_GRATIS   => 'envío gratis a domicilio.',
            ConfiguracionEnvio::MODO_SUCURSAL => 'depende de la ciudad de destino; se calcula en el checkout al elegir la dirección.',
            default                           => (float) $cfg->cfe_costo_fijo > 0
                ? 'costo fijo de ' . $gs($cfg->cfe_costo_fijo) . '.'
                : 'envío sin costo a domicilio.',
        };

        if ((float) $cfg->cfe_monto_minimo > 0 && $cfg->cfe_modo !== ConfiguracionEnvio::MODO_GRATIS) {
            $texto .= ' Envío gratis en compras desde ' . $gs($cfg->cfe_monto_minimo) . '.';
        }

        return $texto . ' También se puede retirar en sucursal sin costo.';
    }

    private function faqVigente()
    {
        return FaqTienda::activas()
            ->whereNotIn('fqt_tema', self::TEMAS_CONFIGURADOS)
            ->get()
            ->reject(fn (FaqTienda $f) => $this->esPlantilla($f->fqt_respuesta));
    }

    /** Textos de plantilla todavía sin completar ("[COMPLETAR: …]", "[RUC]"…). */
    private function esPlantilla(?string $texto): bool
    {
        return $texto === null || trim($texto) === '' || (bool) preg_match('/\[\s*COMPLETAR/i', $texto);
    }

    /** "[Lunes a viernes…]" → "Lunes a viernes…" (respuestas cargadas entre corchetes). */
    private function sinCorchetes(string $texto): string
    {
        return preg_replace('/^\s*\[(.*)\]\s*$/s', '$1', $texto);
    }

    private function pct($valor): string
    {
        return rtrim(rtrim(number_format((float) $valor, 2, ',', ''), '0'), ',') . '%';
    }
}
