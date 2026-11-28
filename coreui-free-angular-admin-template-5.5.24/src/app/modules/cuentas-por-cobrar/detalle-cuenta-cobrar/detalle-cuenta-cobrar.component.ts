import { Component, OnInit } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router } from '@angular/router';
import { ToastrService } from 'ngx-toastr';
import {
  AlertModule, BadgeModule, ButtonModule, CardModule, FormModule,
  ModalModule, SpinnerModule, TableModule,
} from '@coreui/angular';

import {
  ChequeCuota, CuentaCobrarDetalle, CuotaCobrar, EventoHistorial,
  MedioDeclarado, RECIBO_EMITIDO,
} from '../models/cuenta-por-cobrar.model';
import { CuentasPorCobrarService } from '../service/cuentas-por-cobrar.service';
import { ValidarComprobanteCuotaComponent } from '../validar-comprobante-cuota/validar-comprobante-cuota.component';
import { RechazarPagoCuotaComponent } from '../rechazar-pago-cuota/rechazar-pago-cuota.component';
import { RecibirChequeCuotaComponent } from '../recibir-cheque-cuota/recibir-cheque-cuota.component';
import { RechazarChequeCuotaComponent } from '../rechazar-cheque-cuota/rechazar-cheque-cuota.component';
import { RegistrarCobroCuotaComponent } from '../registrar-cobro-cuota/registrar-cobro-cuota.component';

/**
 * Pantalla de Gestión de la Cuenta a Cobrar.
 *
 * Replica el ciclo de Gestión de Pedidos con el recibo en el lugar de la
 * factura:
 *
 *   COMPROBANTE -> validar lo que declaró el cliente
 *   RECIBO      -> [Generar Recibo] emite el documento numerado
 *   PAGO        -> [Registrar cobro] da las cuotas por saldadas
 *
 * Todas las respuestas de validar/rechazar/emitir/cobrar/anular devuelven
 * la cuenta completa, así que la pantalla se refresca con ese payload en
 * lugar de volver a pedir el detalle. Evita un segundo request y, sobre
 * todo, evita que la pantalla quede un instante mostrando datos viejos.
 */
@Component({
  selector: 'app-detalle-cuenta-cobrar',
  standalone: true,
  imports: [
    CommonModule, FormsModule, CardModule, TableModule, ButtonModule,
    BadgeModule, SpinnerModule, FormModule, AlertModule, ModalModule,
    ValidarComprobanteCuotaComponent, RechazarPagoCuotaComponent,
    RecibirChequeCuotaComponent, RechazarChequeCuotaComponent,
    RegistrarCobroCuotaComponent,
  ],
  templateUrl: './detalle-cuenta-cobrar.component.html',
})
export class DetalleCuentaCobrarComponent implements OnInit {
  cuenta: CuentaCobrarDetalle | null = null;
  cargando = false;

  /** cco_id de las cuotas que entrarán en el recibo. */
  seleccion = new Set<number>();

  // Modales
  validarVisible = false;
  rechazarVisible = false;
  recibirChequeVisible = false;
  rechazarChequeVisible = false;
  cobroVisible = false;

  /**
   * Se guarda el cpm_id y no el objeto porque cada respuesta de la API
   * reemplaza la cuenta entera: una referencia al medio viejo quedaría
   * apuntando a datos muertos.
   */
  medioSeleccionadoId: number | null = null;

  generando = false;

  /** Carga de una cuota del cronograma, sin tapar el resto de la pantalla. */
  consultando = false;

    /** Cuotas ya consultadas, por cco_id (null = cuota en curso). Se vacía con cualquier acción. */
  private cache = new Map<number | null, CuentaCobrarDetalle>();

  anularVisible = false;
  motivoAnulacion = '';
  anulando = false;

  descargando = false;
  descargandoFactura = false;

  constructor(
    private service: CuentasPorCobrarService,
    private route: ActivatedRoute,
    private router: Router,
    private toastr: ToastrService,
  ) {}

  ngOnInit(): void {
    const id = Number(this.route.snapshot.paramMap.get('id'));

    if (!id) {
      this.router.navigate(['/cuentas-por-cobrar']);
      return;
    }

    this.cargar(id);
  }

  cargar(id: number): void {
    this.cargando = true;

    this.service.getDetalle(id).subscribe({
      next: (res) => {
        this.aplicar(res.data);
        this.cache.set(null, res.data);
        this.cargando = false;
      },
      error: (err) => {
        this.toastr.error(err?.error?.message ?? 'No se pudo cargar la cuenta', 'Error');
        this.cargando = false;
        this.router.navigate(['/cuentas-por-cobrar']);
      },
    });
  }

  /**
   * Punto único de actualización de la pantalla. La selección se rearma
   * desde operacion.cuotas_sugeridas: con pago declarado son las cuotas
   * que eligió el cliente, y en mostrador la próxima pendiente.
   *
   * Una acción (validar, cobrar, anular...) cambia datos del servidor, así
   * que vacía la caché de cuotas; una simple consulta no.
   */
  private aplicar(data: CuentaCobrarDetalle, origen: 'accion' | 'consulta' = 'accion'): void {
    if (origen === 'accion') this.cache.clear();

    this.cuenta = data;
    this.seleccion = new Set<number>(data.operacion.cuotas_sugeridas);
    this.medioSeleccionadoId = null;
  }

  volver(): void {
    this.router.navigate(['/cuentas-por-cobrar']);
  }

    // ---------- Consulta de una cuota del cronograma ----------

  /**
   * El usuario eligió una cuota del cronograma. Solo importa cuando la
   * cuenta está saldada: ahí no hay cuota "en curso" que mostrar por defecto.
   */
  cuotaElegida = false;

  /** Todas las cuotas pagadas. */
  get cuentaSaldada(): boolean {
    const r = this.cuenta?.resumen;
    return !!r && r.cuotas_total > 0 && r.cuotas_pagadas === r.cuotas_total;
  }

  /** Las tarjetas Comprobante, Recibo y Pago solo se ven cuando se eligió una cuota. */
  get mostrarDetalleCuota(): boolean {
    return this.cuotaElegida;
  }


  /** Las tarjetas muestran una cuota distinta de la que está en curso. */
  get enConsulta(): boolean {
    return !!this.cuenta?.consulta && !this.cuenta.consulta.en_curso;
  }

  /** Aviso "Viendo la cuota N°" con el botón para cerrar el detalle. */
  get mostrarAvisoConsulta(): boolean {
    return this.cuotaElegida;
  }

  get numeroConsultado(): number | null {
    return this.cuenta?.consulta?.numero ?? null;
  }

  /** Fila del cronograma cuyos datos están en las tarjetas. */
  cuotaActiva(c: CuotaCobrar): boolean {
    return c.cco_id === this.cuenta?.consulta?.cuota_id;
  }

  consultarCuota(c: CuotaCobrar): void {
    if (!this.cuenta || this.consultando) return;

    // Sus datos ya están cargados: solo hay que mostrarlos.
    if (this.cuotaActiva(c)) {
      this.cuotaElegida = true;
      return;
    }

    this.pedirCuota(c.cco_id);
  }

    volverAlEnCurso(): void {
    if (!this.cuenta || this.consultando) return;

    // Cuenta saldada: no hay nada que recargar, solo se ocultan las tarjetas.
    if (this.cuentaSaldada) {
      this.cuotaElegida = false;
      return;
    }

    this.pedirCuota(null);
  }

  private pedirCuota(cuotaId: number | null): void {
    if (!this.cuenta) return;

    // Ya consultada: se muestra al instante, sin pedirla de nuevo.
    const guardada = this.cache.get(cuotaId);

    if (guardada) {
      this.cuotaElegida = cuotaId !== null;
      this.aplicar(guardada, 'consulta');
      return;
    }

    this.consultando = true;

    this.service.getDetalle(this.cuenta.ven_id, cuotaId).subscribe({
      next: (res) => {
        this.cache.set(cuotaId, res.data);
        this.cuotaElegida = cuotaId !== null;
        this.aplicar(res.data, 'consulta');
        this.consultando = false;
      },
      error: (err) => {
        this.consultando = false;
        this.toastr.error(err?.error?.message ?? 'No se pudo cargar la cuota', 'Error');
      },
    });
  }


  // ---------- Atajos de lectura ----------

  get declaracion() {
    return this.cuenta?.declaracion ?? null;
  }

  get recibo() {
    return this.cuenta?.recibo ?? null;
  }

  get medios(): MedioDeclarado[] {
    return this.declaracion?.medios ?? [];
  }

  get mediosCheque(): MedioDeclarado[] {
    return this.medios.filter((m) => !!m.cheque);
  }

  /** Oculta la tarjeta COMPROBANTE cuando no hay nada que validar ahí. */
  get soloCheques(): boolean {
    return this.medios.length > 0 && this.mediosCheque.length === this.medios.length;
  }

  get esEmitido(): boolean {
    return this.recibo?.estado === RECIBO_EMITIDO;
  }

  /** El recibo que devuelve la API fue anulado: sirve de antecedente, pero se puede emitir otro. */
  get reciboAnulado(): boolean {
    return this.recibo?.estado === 0;
  }

  /** El medio sobre el que se abrió un modal, releído de la cuenta actual. */
  get medioSeleccionado(): MedioDeclarado | null {
    return this.medios.find((m) => m.cpm_id === this.medioSeleccionadoId) ?? null;
  }

    // ---------- Tarjetas de la columna lateral ----------

  get cliente() {
    return this.cuenta?.cliente ?? null;
  }
  
    /** «Cliente desde» y «Pedidos anteriores»: mismos datos que la tarjeta Cliente de Pedidos. */
  get clienteDesde(): string | null {
    return (this.cuenta?.cliente as any)?.cliente_desde ?? null;
  }

  get pedidosAnteriores(): number {
    return (this.cuenta?.cliente as any)?.pedidos_anteriores ?? 0;
  }

  verHistorialCliente(): void {
    const id = this.cuenta?.resumen.cliente.cli_id;
    if (!id) return;

    // Usar la MISMA ruta que el botón «Ver historial del cliente» de Gestión de Pedidos.
    this.router.navigate(['/clientes', id]);
  }

  get factura() {
    return this.cuenta?.factura ?? null;
  }

  get origen() {
    return this.cuenta?.origen ?? null;
  }

  get historial(): EventoHistorial[] {
    return this.cuenta?.historial ?? [];
  }

  /**
   * Enlace de WhatsApp para la gestión de mora. null si el teléfono que
   * figura no es un celular paraguayo válido: es preferible no ofrecer el
   * botón antes que abrir un chat equivocado.
   */
  get whatsappUrl(): string | null {
    const numero = this.normalizarCelularPy(this.cliente?.telefono ?? '');

    if (!numero) return null;

    const mensaje = `Hola, le escribimos de la tienda por la factura `
      + `${this.cuenta?.resumen.factura.numero} de su compra a crédito.`;

    return `https://wa.me/${numero}?text=${encodeURIComponent(mensaje)}`;
  }

  /**
   * Celular paraguayo en formato internacional y sin "+", que es lo que
   * exige wa.me. Acepta 0981123456, 0981 123 456, +595981123456...
   */
  private normalizarCelularPy(texto: string): string | null {
    let d = (texto ?? '').replace(/\D/g, '');

    if (d.startsWith('595')) d = d.slice(3);
    if (d.startsWith('0')) d = d.slice(1);

    return /^9\d{8}$/.test(d) ? `595${d}` : null;
  }

  // ---------- Selección de cuotas ----------

  get cuotasSeleccionables(): CuotaCobrar[] {
    return (this.cuenta?.cuotas ?? []).filter((c) => c.puede_cobrar);
  }

  /**
   * Con pago declarado la selección es fija: el recibo tiene que cubrir
   * exactamente las cuotas que declaró el cliente, porque emitirlo por un
   * subconjunto dejaría su pago a medio confirmar. Sólo el cobro en
   * mostrador deja elegir.
   */
  get seleccionBloqueada(): boolean {
    if (this.esEmitido) return true;

    const d = this.declaracion;
    return !!d && d.estado.codigo !== 'RECHAZADO';
  }

  /** Elegible: es la próxima pendiente o viene justo después de una tildada. */
  elegible(c: CuotaCobrar): boolean {
    if (this.seleccionBloqueada) return false;

    const lista = this.cuotasSeleccionables;
    const i = lista.findIndex((p) => p.cco_id === c.cco_id);

    if (i < 0) return false;

    return i === 0 || this.seleccion.has(lista[i - 1].cco_id);
  }

  seleccionada(c: CuotaCobrar): boolean {
    return this.seleccion.has(c.cco_id);
  }

  /**
   * Tildar agrega la cuota y las anteriores; destildar quita esa y todas
   * las posteriores, porque dejar un hueco rompería el orden consecutivo
   * que el backend va a exigir igual.
   */
  alternar(c: CuotaCobrar): void {
    if (this.seleccionBloqueada) return;

    const lista = this.cuotasSeleccionables;
    const i = lista.findIndex((p) => p.cco_id === c.cco_id);

    if (i < 0) return;

    this.cuotaElegida = true;   // <-- agregar: tildar una cuota abre las tarjetas

    if (this.seleccion.has(c.cco_id)) {
      lista.slice(i).forEach((p) => this.seleccion.delete(p.cco_id));
      return;
    }

    lista.slice(0, i + 1).forEach((p) => this.seleccion.add(p.cco_id));
  }

  get totalSeleccionado(): number {
    return (this.cuenta?.cuotas ?? [])
      .filter((c) => this.seleccion.has(c.cco_id))
      .reduce((suma, c) => suma + c.importe, 0);
  }

  // ---------- Tarjeta Comprobante ----------

  abrirValidar(medio: MedioDeclarado): void {
    this.medioSeleccionadoId = medio.cpm_id;
    this.validarVisible = true;
  }

  abrirRechazar(medio: MedioDeclarado): void {
    this.medioSeleccionadoId = medio.cpm_id;
    this.rechazarVisible = true;
  }

  /** El modal de validación puede derivar al de rechazo. */
  onPedirRechazo(medio: MedioDeclarado): void {
    this.abrirRechazar(medio);
  }

  onGestionado(data: CuentaCobrarDetalle): void {
    this.cuotaElegida = true;
    this.aplicar(data);
  }

  /**
   * Ver y descargar usan la misma descarga por blob: la ruta del
   * comprobante exige token JWT, así que un <a href> directo daría 401.
   */
  verComprobante(medio: MedioDeclarado): void {
    this.obtenerComprobante(medio, (blobUrl) => {
      window.open(blobUrl, '_blank');
      setTimeout(() => window.URL.revokeObjectURL(blobUrl), 60000);
    });
  }

  descargarComprobante(medio: MedioDeclarado): void {
    this.obtenerComprobante(medio, (blobUrl) => {
      const enlace = document.createElement('a');
      enlace.href = blobUrl;
      enlace.download = medio.comprobante?.archivo ?? 'comprobante';
      enlace.click();
      window.URL.revokeObjectURL(blobUrl);
    });
  }

  private obtenerComprobante(medio: MedioDeclarado, accion: (blobUrl: string) => void): void {
    if (this.descargando) return;

    this.descargando = true;

    this.service.comprobante(medio.cpm_id).subscribe({
      next: (blob) => {
        accion(window.URL.createObjectURL(blob));
        this.descargando = false;
      },
      error: () => {
        this.toastr.error('No se pudo obtener el comprobante', 'Error');
        this.descargando = false;
      },
    });
  }

  // ---------- Tarjeta Recepción de Cheque ----------

  abrirRecibirCheque(medio: MedioDeclarado): void {
    this.medioSeleccionadoId = medio.cpm_id;
    this.recibirChequeVisible = true;
  }

  abrirRechazarCheque(medio: MedioDeclarado): void {
    this.medioSeleccionadoId = medio.cpm_id;
    this.rechazarChequeVisible = true;
  }

  /** Contador del encabezado: «1 de 2 cheques recibidos». */
  get contadorCheques(): string {
    const d = this.declaracion;
    if (!d) return '';

    return d.cheques_total === 1
      ? (d.cheques_recibidos === 1 ? 'Cheque recibido' : 'Cheque en espera')
      : `${d.cheques_recibidos} de ${d.cheques_total} cheques recibidos`;
  }

  /**
   * Tiempo que le queda al cliente para acercar el papel.
   *
   * El «ya venció» lo decide chq.vencido en el backend, no esta cuenta: el
   * reloj del navegador del administrador puede estar corrido. Acá sólo se
   * traduce a algo legible para sucursal.
   */
  plazoRestante(chq: ChequeCuota): string {
    if (!chq.vence) return '';

    const restanteMs = new Date(chq.vence).getTime() - Date.now();
    if (restanteMs <= 0) return 'Plazo vencido';

    const horas = Math.floor(restanteMs / 3600000);
    const minutos = Math.floor((restanteMs % 3600000) / 60000);

    return horas > 0 ? `Quedan ${horas} h ${minutos} min` : `Quedan ${minutos} min`;
  }

  // ---------- Tarjeta Recibo ----------

  get puedeGenerar(): boolean {
    return !!this.cuenta?.operacion.puede_generar_recibo
      && this.seleccion.size > 0
      && !this.generando;
  }

  /** Por qué [Generar Recibo] está deshabilitado. Lo explica la API. */
  get motivoRecibo(): string {
    if (this.cuenta?.operacion.motivo_recibo) {
      return this.cuenta.operacion.motivo_recibo;
    }

    return this.seleccion.size === 0
      ? 'Seleccioná en el cronograma las cuotas que cubre el recibo.'
      : '';
  }

  generarRecibo(): void {
    if (!this.puedeGenerar) return;

    this.generando = true;

    this.service.generarRecibo({ cuotas: [...this.seleccion] }).subscribe({
      next: (res) => {
        this.toastr.success(res.message, 'Recibo emitido');
          if (res.envio && !res.envio.enviado) {
            this.toastr.warning(
              `${res.envio.detalle} Podés usar «Reenviar recibo».`,
              'El correo no se envió',
          );
        }
        this.aplicar(res.data);
        this.generando = false;
      },
      error: (err) => {
        this.generando = false;
        this.toastr.error(this.primerError(err, 'No se pudo generar el recibo'), 'Error');
      },
    });
  }

    // ---------- Presentación de la tarjeta Pago ----------

  /** Badge del encabezado: lo que importa es el estado del cobro. */
    get estadoPagoGeneral(): { color: string; texto: string } {
    const r = this.recibo;

    if (r?.estado === 1) return { color: 'success', texto: 'Cobrado' };
    if (r?.estado === 2) return { color: 'warning', texto: 'Cobro pendiente' };
    if (r) return { color: 'secondary', texto: 'Recibo anulado' };

    const d = this.declaracion;

    return d
      ? { color: this.colorEstadoPago(d.estado.codigo), texto: d.estado.descripcion ?? 'Pago declarado' }
      : { color: 'secondary', texto: 'Sin pago' };
  }

  get modalidadPago(): string {
    const d = this.declaracion;

    if (!d) return this.recibo ? 'Cobro en mostrador' : '—';

    return d.dividido ? `Pago dividido (${d.cantidad} medios)` : 'Pago único';
  }

  get totalPago(): number {
    return this.recibo?.monto ?? this.declaracion?.monto ?? 0;
  }

  // ---------- Tarjeta Pago ----------

  abrirCobro(): void {
    this.cobroVisible = true;
  }

    // ---------- Ver y reenviar el recibo ----------

  descargandoRecibo = false;
  reenvioVisible = false;
  reenviando = false;
  canalReenvio: 'CORREO' | 'WHATSAPP' = 'CORREO';
  destinoReenvio = '';

  verRecibo(): void {
    this.obtenerRecibo((blobUrl) => {
      window.open(blobUrl, '_blank');
      setTimeout(() => window.URL.revokeObjectURL(blobUrl), 60000);
    });
  }

  descargarRecibo(): void {
    this.obtenerRecibo((blobUrl) => {
      const enlace = document.createElement('a');
      enlace.href = blobUrl;
      enlace.download = `Recibo_${this.recibo?.numero ?? ''}.pdf`;
      enlace.click();
      window.URL.revokeObjectURL(blobUrl);
    });
  }

  private obtenerRecibo(accion: (blobUrl: string) => void): void {
    const rec = this.recibo;
    if (!rec || this.descargandoRecibo) return;

    this.descargandoRecibo = true;

    this.service.reciboPdf(rec.rec_id).subscribe({
      next: (blob) => {
        accion(window.URL.createObjectURL(blob));
        this.descargandoRecibo = false;
      },
      error: async (err) => {
        this.descargandoRecibo = false;

        let mensaje = 'No se pudo obtener el PDF del recibo';

        // Con responseType blob, el error también llega como Blob.
        if (err?.error instanceof Blob) {
          try {
            mensaje = JSON.parse(await err.error.text())?.message ?? mensaje;
          } catch {}
        }

        this.toastr.error(mensaje, 'Error');
      },
    });
  }

  abrirReenvioRecibo(): void {
    this.canalReenvio = 'CORREO';
    this.destinoReenvio = this.destinoSugerido('CORREO');
    this.reenvioVisible = true;
  }

  cambiarCanalReenvio(): void {
    this.destinoReenvio = this.destinoSugerido(this.canalReenvio);
  }

  private destinoSugerido(canal: 'CORREO' | 'WHATSAPP'): string {
    const cli = this.cuenta?.cliente;
    return (canal === 'WHATSAPP' ? cli?.telefono : cli?.correo) ?? '';
  }

  confirmarReenvio(): void {
    const rec = this.recibo;
    if (!rec || this.reenviando) return;

    this.reenviando = true;

    this.service
      .reenviarRecibo(rec.rec_id, this.canalReenvio, this.destinoReenvio.trim() || null)
      .subscribe({
        next: (res) => {
          this.toastr.success(res.message, 'Recibo reenviado');
          this.aplicar(res.data);
          this.reenvioVisible = false;
          this.reenviando = false;
        },
        error: (err) => {
          this.reenviando = false;
          this.toastr.error(this.primerError(err, 'No se pudo reenviar el recibo'), 'Error');
        },
      });
  }

  /** Envío asistido: el celular se normaliza igual que en la gestión de mora. */
  get whatsappReciboUrl(): string | null {
    const numero = this.normalizarCelularPy(this.destinoReenvio);
    if (!numero) return null;

    const mensaje = `Hola, le enviamos el recibo ${this.recibo?.numero} por el pago de sus `
      + `cuotas de la factura ${this.cuenta?.resumen.factura.numero}.`;

    return `https://wa.me/${numero}?text=${encodeURIComponent(mensaje)}`;
  }

  abrirWhatsappRecibo(): void {
    const url = this.whatsappReciboUrl;
    if (!url) return;

    window.open(url, '_blank', 'noopener');
  }

  // ---------- Anular recibo ----------

  abrirAnular(): void {
    this.motivoAnulacion = '';
    this.anularVisible = true;
  }

  get puedeAnular(): boolean {
    return this.motivoAnulacion.trim().length >= 5 && !this.anulando;
  }

  confirmarAnulacion(): void {
    const rec = this.recibo;
    if (!rec || !this.puedeAnular) return;

    this.anulando = true;

    this.service.anularRecibo(rec.rec_id, this.motivoAnulacion.trim()).subscribe({
      next: (res) => {
        this.toastr.success(res.message, 'Recibo anulado');
        this.aplicar(res.data);
        this.anulando = false;
        this.anularVisible = false;
      },
      error: (err) => {
        this.anulando = false;
        this.toastr.error(this.primerError(err, 'No se pudo anular el recibo'), 'Error');
      },
    });
  }

  // ---------- Tarjeta Factura a crédito ----------

  /**
   * [Ver Factura] y [Descargar PDF] comparten la descarga por blob: la
   * ruta del KuDE exige token JWT, así que un <a href> directo daría 401.
   */
  verFactura(): void {
    this.obtenerFactura((blobUrl) => {
      window.open(blobUrl, '_blank');
      setTimeout(() => window.URL.revokeObjectURL(blobUrl), 60000);
    });
  }

  descargarFactura(): void {
    this.obtenerFactura((blobUrl) => {
      const enlace = document.createElement('a');
      enlace.href = blobUrl;
      enlace.download = `${this.factura?.numero ?? 'factura'}.pdf`;
      enlace.click();
      window.URL.revokeObjectURL(blobUrl);
    });
  }

  private obtenerFactura(accion: (blobUrl: string) => void): void {
    if (!this.cuenta || this.descargandoFactura) return;

    this.descargandoFactura = true;

    this.service.facturaPdf(this.cuenta.ven_id).subscribe({
      next: (blob) => {
        accion(window.URL.createObjectURL(blob));
        this.descargandoFactura = false;
      },
      error: async (err) => {
        this.descargandoFactura = false;

        let mensaje = 'No se pudo obtener el PDF de la factura';

        // Con responseType blob, el error también llega como Blob.
        if (err?.error instanceof Blob) {
          try {
            mensaje = JSON.parse(await err.error.text())?.message ?? mensaje;
          } catch {}
        }

        this.toastr.error(mensaje, 'Error');
      },
    });
  }

  // ---------- Tarjeta Origen de la deuda ----------

  irAlPedido(pedId: number): void {
    this.router.navigate(['/pedidos', pedId]);
  }

  irALaSolicitud(scrId: number): void {
    this.router.navigate(['/solicitudes-credito', scrId]);
  }

  // ---------- Presentación ----------

  /** 1 Emitida · 2 Cobrada · 9 Anulada. */
  colorEstadoFactura(estado: number | undefined): string {
    switch (estado) {
      case 2:  return 'success';
      case 9:  return 'danger';
      default: return 'primary';
    }
  }

  /** Estado SIFEN: 1 Pendiente · 2 Aprobada · 3 Rechazada. */
  colorEstadoFe(estado: number | undefined): string {
    switch (estado) {
      case 2:  return 'success';
      case 3:  return 'danger';
      default: return 'warning';
    }
  }

  /** Color del borde de cada evento del historial. */
  claseHistorial(tipo: string): string {
    switch (tipo) {
      case 'VALIDACION':
      case 'CHEQUE_RECIBIDO':
      case 'COBRO':           return 'border-success';
      case 'RECHAZO':
      case 'ANULACION':       return 'border-danger';
      case 'RECIBO_EMITIDO':  return 'border-warning';
      case 'DECLARACION':     return 'border-info';
      default:                return 'border-secondary';
    }
  }

  colorEstadoCuenta(codigo: string | undefined): string {
    switch (codigo) {
      case 'CANCELADA': return 'success';
      case 'VENCIDA':   return 'danger';
      case 'AL_DIA':    return 'warning';
      default:          return 'secondary';
    }
  }

  colorEstadoPago(codigo: string | null | undefined): string {
    switch (codigo) {
      case 'CONFIRMADO':     return 'success';
      case 'RECHAZADO':      return 'danger';
      case 'PAGO_VERIFICAR': return 'warning';
      case 'PENDIENTE_PAGO': return 'info';
      default:               return 'secondary';
    }
  }

  colorEstadoCheque(estado: string | null | undefined): string {
    switch (estado) {
      case 'ACREDITADO':   return 'success';
      case 'RECIBIDO':     return 'info';
      case 'EN_ESPERA':    return 'warning';
      case 'DESCARTADO':   return 'info';
      case 'NO_ENTREGADO': return 'danger';
      case 'RECHAZADO':    return 'danger';
      default:             return 'secondary';
    }
  }

  colorEstadoCuota(c: CuotaCobrar): string {
    if (c.estado === 'COBRADA') return 'success';
    if (c.estado === 'ANULADA') return 'secondary';
    return c.vencida ? 'danger' : 'warning';
  }

  etiquetaEstadoCuota(c: CuotaCobrar): string {
    if (c.estado === 'PENDIENTE') return c.vencida ? 'Vencida' : 'Pendiente';
    return c.estado === 'COBRADA' ? 'Cobrada' : 'Anulada';
  }

  /** 0 anulado · 1 cobrado · 2 emitido. */
  colorEstadoRecibo(estado: number | undefined): string {
    switch (estado) {
      case 1:  return 'success';
      case 2:  return 'warning';
      default: return 'secondary';
    }
  }

  formatoGs(valor: number): string {
    return new Intl.NumberFormat('es-PY', { maximumFractionDigits: 0 }).format(valor ?? 0);
  }

  /** Primer mensaje útil de un 422 o de un error genérico. */
  private primerError(err: any, porDefecto: string): string {
    const errores = err?.error?.errors;

    if (errores) {
      const primero = Object.values(errores)[0] as string[];
      return primero?.[0] ?? porDefecto;
    }

    return err?.error?.message ?? porDefecto;
  }
}