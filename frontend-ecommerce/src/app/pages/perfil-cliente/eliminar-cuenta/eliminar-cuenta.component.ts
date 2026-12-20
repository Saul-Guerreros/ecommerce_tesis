import { CommonModule } from '@angular/common';
import { Component, ElementRef, NgZone, OnInit, ViewChild } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ToastrService } from 'ngx-toastr';
import { environment } from '../../../../environments/environment';
import { GoogleIdentityService } from '../../../core/services/google-identity.service';
import { EstadoEliminacion, PerfilClienteService } from '../../../core/services/perfil-cliente.service';
import { AuthService } from '../../auth/service/auth.service';

/**
 * Eliminación de la cuenta (derecho de supresión de datos personales).
 * El backend anonimiza la cuenta y conserva solo lo que exige la ley
 * (facturas y pedidos). Se confirma escribiendo ELIMINAR y reautenticándose.
 */
@Component({
  selector: 'app-eliminar-cuenta',
  standalone: true,
  imports: [CommonModule, FormsModule],
  templateUrl: './eliminar-cuenta.component.html',
  styleUrl: './eliminar-cuenta.component.css',
})
export class EliminarCuentaComponent implements OnInit {
  static readonly FRASE = 'ELIMINAR';

  cargando = true;
  estado: EstadoEliminacion | null = null;
  eliminando = false;

  confirmacion = '';
  password = '';

  /** Botón de Google: solo para cuentas vinculadas (su contraseña es aleatoria). */
  @ViewChild('googleBtn') set googleBtn(el: ElementRef<HTMLDivElement> | undefined) {
    if (el && this.estado?.confirma_con_google) this.renderizarGoogle(el.nativeElement);
  }

  constructor(
    private perfilService: PerfilClienteService,
    private authService: AuthService,
    private googleIdentity: GoogleIdentityService,
    private toastr: ToastrService,
    private zone: NgZone,
  ) {}

  ngOnInit(): void {
    this.perfilService.estadoEliminacion().subscribe({
      next: (estado) => {
        this.estado = estado;
        this.cargando = false;
      },
      error: () => {
        this.cargando = false;
        this.toastr.error('No se pudo comprobar el estado de tu cuenta.', 'Error');
      },
    });
  }

  get fraseCorrecta(): boolean {
    return this.confirmacion.trim() === EliminarCuentaComponent.FRASE;
  }

  eliminarConPassword(): void {
    if (!this.password) {
      this.toastr.warning('Ingresá tu contraseña para confirmar.', 'Falta la contraseña');
      return;
    }
    this.eliminar({ password: this.password });
  }

  private eliminar(credencial: { password?: string; google_credential?: string }): void {
    if (this.eliminando) return;
    if (!this.fraseCorrecta) {
      this.toastr.warning(`Escribí ${EliminarCuentaComponent.FRASE} para confirmar.`, 'Confirmación');
      return;
    }

    this.eliminando = true;
    this.perfilService
      .eliminarCuenta({ confirmacion: EliminarCuentaComponent.FRASE, ...credencial })
      .subscribe({
        next: (resp) => {
          this.toastr.success(resp.message, 'Cuenta eliminada');
          // El identificador anónimo del dispositivo deja de asociarse a esta persona.
          localStorage.removeItem('zi_visitante');
          this.authService.sesionExpirada('/');
        },
        error: (err) => {
          this.eliminando = false;
          if (err.status === 409 && err.error?.bloqueos && this.estado) {
            this.estado = { ...this.estado, puede_eliminar: false, bloqueos: err.error.bloqueos };
          }
          this.toastr.error(err.error?.message || 'No se pudo eliminar la cuenta.', 'Error');
        },
      });
  }

  private renderizarGoogle(contenedor: HTMLElement): void {
    this.googleIdentity
      .renderizarBoton(contenedor, environment.GOOGLE_CLIENT_ID, (credential) =>
        // El callback de Google corre fuera de Angular.
        this.zone.run(() => this.eliminar({ google_credential: credential }))
      )
      .catch((err) => console.error(err));
  }
}
