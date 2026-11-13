<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class RecuperarContrasenaMail extends Mailable
{
    use Queueable, SerializesModels;

    public string $urlRecuperacion;

    public function __construct(string $urlRecuperacion)
    {
        $this->urlRecuperacion = $urlRecuperacion;
    }

    public function build()
    {
        return $this
            ->subject('Recuperación de contraseña - Dental Romo')
            ->html('
                <div style="font-family: Arial, sans-serif; max-width: 600px; margin: auto; padding: 25px; color: #333;">
                    <h2 style="color: #702c3b;">Dental Romo</h2>
                    <h3>Recuperación de contraseña</h3>
                    <p>Hemos recibido una solicitud para restablecer la contraseña de tu cuenta.</p>
                    <p>Para crear una contraseña nueva, haz clic en el siguiente botón:</p>
                    <p style="text-align: center; margin: 30px 0;">
                        <a href="' . e($this->urlRecuperacion) . '"
                           style="background: #702c3b; color: white; padding: 13px 24px; text-decoration: none; border-radius: 6px;">
                            Restablecer contraseña
                        </a>
                    </p>
                    <p>Este enlace estará disponible durante 60 minutos y solo podrá utilizarse una vez.</p>
                    <p>Si no solicitaste este cambio, puedes ignorar este mensaje.</p>
                    <hr>
                    <p style="font-size: 12px; color: #777;">Este mensaje fue generado automáticamente por Dental Romo.</p>
                </div>
            ');
    }
}
