<?php

namespace App\Notifications\Ficha;

use App\Support\Ficha\MarcaFicha;
use Illuminate\Notifications\Messages\MailMessage;

/** E-mail com a cara da Ficha. O remetente segue o da OficialData até o domínio novo ter SPF e DKIM. */
final class EmailFicha
{
    public static function montar(string $assunto, string $titulo, string $texto, string $botao, string $url, array $linhas = []): MailMessage
    {
        return (new MailMessage)->subject($assunto)->from((string) config('mail.from.address'), MarcaFicha::NOME)
            ->view('ficha.email', compact('titulo', 'texto', 'botao', 'url', 'linhas'));
    }
}
