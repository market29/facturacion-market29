<?php

namespace App\Mail;

use App\Models\Company;
use App\Models\Document;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class DocumentoMail extends Mailable
{
    public function __construct(public Document $doc, public string $zip, public bool $archivo = false) {}

    /** Asunto con el formato exigido por la DIAN: NIT;Razón social;Número;Tipo;Nombre comercial */
    public function envelope(): Envelope
    {
        $c = Company::get();
        if ($this->archivo) {
            return new Envelope(subject: "{$this->doc->tipo_nombre} {$this->doc->numero_completo} aceptada por la DIAN · {$this->doc->contact->nombre} · ".number_format($this->doc->total, 0, ',', '.').' COP');
        }

        return new Envelope(subject: "{$c->nit};{$c->razon_social};{$this->doc->numero_completo};{$this->doc->tipo};".($c->nombre_comercial ?: $c->razon_social));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.documento', with: ['doc' => $this->doc, 'empresa' => Company::get(), 'archivo' => $this->archivo]);
    }

    public function attachments(): array
    {
        return [Attachment::fromPath($this->zip)->as($this->doc->numero_completo.'.zip')->withMime('application/zip')];
    }
}
