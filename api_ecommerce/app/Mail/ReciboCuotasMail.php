<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Recibo de pago de cuotas con el PDF adjunto. El PDF viaja en memoria:
 * se genera en el momento y no se guarda en disco.
 */
class ReciboCuotasMail extends Mailable
{
    public function __construct(
        public string $numero,
        public string $empresa,
        public ?string $nombre,
        public string $factura,
        public string $cuotas,      // "la cuota N° 1" / "las cuotas N° 1, 2"
        public float $monto,
        public string $pdf,         // binario del PDF
        public string $nombreArchivo,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Recibo {$this->numero} · {$this->empresa}");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.recibo-cuotas');
    }

    /** @return array<int, Attachment> */
    public function attachments(): array
    {
        return [
            Attachment::fromData(fn () => $this->pdf, $this->nombreArchivo)
                ->withMime('application/pdf'),
        ];
    }
}