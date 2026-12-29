import { Component, ElementRef, NgZone, OnInit, ViewChild, afterNextRender } from '@angular/core';
import { ToastrService } from 'ngx-toastr';
import { AuthService } from '../service/auth.service';
import { ActivatedRoute, Router, RouterModule } from '@angular/router';
import { FormsModule } from '@angular/forms';
import { CarritoService } from '../../../core/services/carrito.service';
import { GoogleIdentityService } from '../../../core/services/google-identity.service';
import { environment } from '../../../../environments/environment';

@Component({
  selector: 'app-login',
  standalone: true,
  imports: [FormsModule, RouterModule],
  templateUrl: './login.component.html',
  styleUrl: './login.component.css',
})
export class LoginComponent implements OnInit {
  email = '';
  password = '';
  /** true: sesión de 30 días. false: duración normal (JWT_TTL). */
  remember = false;
  code_user = '';

  /** Ruta a la que volver tras iniciar sesión (ej. /proceso-de-pago). */
  redirect = '/';

  /** Bloquea el botón mientras dura login + sincronización del carrito. */
  procesando = false;

  /** Contenedor donde Google dibuja su botón oficial. */
  @ViewChild('googleBtn') googleBtn?: ElementRef<HTMLDivElement>;

  constructor(
    private toastr: ToastrService,
    private authService: AuthService,
    private carritoService: CarritoService,
    private googleIdentity: GoogleIdentityService,
    private zone: NgZone,
    public router: Router,
    public activedRoute: ActivatedRoute,
  ) {
    // Solo en el navegador, después del primer render (compatible con SSR)
    afterNextRender(() => this.renderizarBotonGoogle());
  }

  ngOnInit(): void {
    if (this.authService.token && this.authService.user) {
      setTimeout(() => this.router.navigateByUrl('/'), 500);
      return;
    }

    this.activedRoute.queryParams.subscribe((resp: any) => {
      this.code_user = resp.code;
      // Solo rutas internas: evita redirecciones abiertas a dominios externos.
      this.redirect = resp.redirect?.startsWith('/') ? resp.redirect : '/';
    });

    if (this.code_user) {
      this.verificarCorreo();
    }
  }

  /**
   * Link del correo de activación (/login?code=...): verifica, deja la sesión
   * iniciada y va directo al home, sin esperas fijas ni segundo login.
   */
  private verificarCorreo(): void {
    this.procesando = true;
    this.authService.verificarCorreo(this.code_user).subscribe({
      next: (ok) => {
        if (!ok) {
          this.falloVerificacion('No se pudo verificar tu correo. Intentá iniciar sesión.');
          return;
        }
        this.toastr.success('Tu correo fue verificado. ¡Bienvenido a la tienda!', 'Cuenta verificada');
        this.sincronizarCarrito();
      },
      error: (err) =>
        this.falloVerificacion(
          err?.error?.error || 'El enlace de verificación no es válido, ya fue usado o venció.'
        ),
    });
  }

  private falloVerificacion(mensaje: string): void {
    this.procesando = false;
    this.toastr.error(mensaje, 'Verificación');
    // Quita el código de la URL (un recargo no vuelve a intentar con un link usado).
    this.router.navigate([], { queryParams: { code: null }, queryParamsHandling: 'merge', replaceUrl: true });
  }

  login(): void {
    if (this.procesando) return;

    if (!this.email.trim() || !this.password) {
      this.toastr.warning('Ingresá tu correo y tu contraseña.', 'Datos incompletos');
      return;
    }

    this.procesando = true;
    this.authService.login(this.email.trim(), this.password, this.remember).subscribe({
      next: (resp: any) =>
        this.procesarRespuestaLogin(
          resp,
          'Correo o contraseña incorrectos. Si tu cuenta es nueva, revisá tu correo para activarla.'
        ),
      error: (err) => this.manejarErrorLogin(err),
    });
  }

  /** Pide a Google que dibuje su botón dentro de #googleBtn. */
  private renderizarBotonGoogle(): void {
    if (!this.googleBtn) return;

    this.googleIdentity
      .renderizarBoton(this.googleBtn.nativeElement, environment.GOOGLE_CLIENT_ID, (credential) =>
        // El callback de Google corre fuera de Angular: se reingresa a la zona.
        this.zone.run(() => this.loginConGoogle(credential))
      )
      .catch((err) => console.error(err));
  }

  private loginConGoogle(credential: string): void {
    if (this.procesando) return;
    this.procesando = true;

    this.authService.loginGoogle(credential, this.remember).subscribe({
      next: (resp: any) =>
        this.procesarRespuestaLogin(resp, 'Esta cuenta de Google no tiene acceso a la tienda.'),
      error: (err) => this.manejarErrorLogin(err),
    });
  }

  /** Respuesta común para login con correo y con Google. */
  private procesarRespuestaLogin(resp: any, mensajeNoAutorizado: string): void {
    if (resp === true) {
      this.toastr.success('¡Bienvenido a la tienda!', 'Sesión iniciada');
      this.sincronizarCarrito();
      return;
    }

    this.procesando = false;

    // 423 = cuenta bloqueada (manual o temporal); 429 = demasiados intentos.
    // El backend manda el mensaje con el tiempo de espera.
    if (resp?.status === 423 || resp?.status === 429) {
      const temporal = resp.status === 429 || resp.error?.codigo === 'CUENTA_BLOQUEADA_TEMPORAL';
      this.toastr.error(
        resp.error?.error || 'Tu cuenta fue bloqueada. Contactá al soporte.',
        temporal ? 'Esperá un momento' : 'Cuenta bloqueada'
      );
      return;
    }

    if (resp?.status === 401) {
      const codigo = resp.error?.codigo;
      // Con credenciales correctas, el backend ya manda un mensaje específico y seguro.
      const mensaje =
        codigo === 'CORREO_NO_VERIFICADO' || codigo === 'SIN_ACCESO'
          ? resp.error.error
          : mensajeNoAutorizado;
      this.toastr.error(mensaje, 'No se pudo ingresar');
      return;
    }

    this.toastr.error('No se pudo iniciar sesión. Intentá nuevamente.', 'Error');
  }

  private manejarErrorLogin(err: any): void {
    this.procesando = false;
    console.error('Error en el login:', err);
    this.toastr.error('No se pudo iniciar sesión. Intentá nuevamente.', 'Error');
  }

  /**
   * Vuelca el carrito del invitado (localStorage) al carrito del usuario
   * y recién ahí redirige. Si falla, igual redirige: la sesión ya existe.
   */
  private sincronizarCarrito(): void {
    this.carritoService.sincronizarTrasLogin().subscribe({
      next: (resp: any) => {
        if (resp?.omitidos?.length) {
          resp.omitidos.forEach((item: any) => this.toastr.warning(item.motivo, 'Carrito'));
        }
        this.procesando = false;
        this.irAlDestino();
      },
      error: (err) => {
        console.error('No se pudo sincronizar el carrito:', err);
        this.procesando = false;
        this.irAlDestino();
      },
    });
  }

  /** replaceUrl: el botón «atrás» no vuelve al login (ni al link con el código). */
  private irAlDestino(): void {
    this.router.navigateByUrl(this.redirect, { replaceUrl: true });
  }
}