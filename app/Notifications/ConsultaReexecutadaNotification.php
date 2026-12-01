<?php

namespace App\Notifications;

use App\Support\Mail\Blocos;
use App\Support\Mail\KitDocumentos;
use App\Support\Mail\VereditoFonte;
use App\Support\NomeFonte;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * "A fonte que faltava foi refeita e o resultado chegou" — entrega diferida de RE-EXECUÇÃO
 * (`consultas:backfill-fonte`), quando o furo foi NOSSO.
 *
 * 🔴 Irmã da {@see ConsultaPendenteResolvida}, e separada dela de propósito: aquela diz
 * *"porque o órgão oficial estava fora do ar"*, que é verdade na pendura e MENTIRA aqui. No lote 622
 * (2026-09-10) o TRT12 estava de pé: a nossa requisição foi que saiu com `nome` junto do `cpf`, a
 * origem devolveu `607` cobrado, o cliente foi estornado e a certidão só saiu depois do fix. Reusar
 * o texto da irmã teria posto a culpa no tribunal por um defeito de código nosso.
 *
 * O que muda no conteúdo, além da causa: na pendura o valor ficou RESERVADO e é confirmado agora; na
 * re-execução o cliente **já foi estornado** e a emissão saiu por nossa conta — dizer "não foi
 * cobrado de novo" seria pouco e soaria evasivo. O e-mail afirma as duas coisas: o estorno continua
 * com ele e esta entrega é sem custo.
 *
 * Recebe ITENS, não models: serve a qualquer chamador (hoje o comando de backfill) e o payload da
 * fila fica só com escalares, como na irmã.
 */
class ConsultaReexecutadaNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<array{fonte: string, documento: ?string, status: ?string, arquivo: ?string}>  $itens
     */
    public function __construct(public array $itens, public int $loteId, public ?float $estornado = null) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $quantidade = count($this->itens);
        $umaSo = $quantidade === 1;

        $mail = Blocos::comEtiqueta(new MailMessage, 'Resultado disponível', Blocos::VERDE);

        [$anexou, $documentos] = KitDocumentos::anexar(
            $mail,
            array_column($this->itens, 'arquivo'),
            KitDocumentos::nomeDoZip($this->loteId),
            $this->loteId,
            array_column($this->itens, 'fonte', 'arquivo'),
        );

        $mail->subject($umaSo
                ? 'A consulta que faltava na sua pesquisa já está disponível'
                : "As {$quantidade} consultas que faltavam já estão disponíveis")
            ->greeting('O que faltava já chegou.')
            ->line($umaSo
                ? 'Uma das fontes da sua consulta não trouxe resultado na hora, por uma falha **nossa** '
                    .'na chamada ao órgão, não do órgão. Corrigimos, refizemos a consulta e o '
                    .'resultado já está no seu histórico.'
                : 'Algumas fontes da sua consulta não trouxeram resultado na hora, por uma falha '
                    .'**nossa** nas chamadas aos órgãos, não dos órgãos. Corrigimos, refizemos as '
                    .'consultas e os resultados já estão no seu histórico.')
            ->line(Blocos::ficha(
                collect($this->itens)
                    ->mapWithKeys(fn ($i) => [NomeFonte::de($i['fonte']) => $this->valorDaLinha($i)])
                    ->all(),
                $umaSo ? 'Consulta concluída' : 'Consultas concluídas',
            ));

        // 🔴 O alcance de cada certidão entregue — ver `RessalvaDeLeitura`. Sem isto a linha diria
        // "Negativa" sobre uma certidão que cobre uma comarca, ou só condenação transitada.
        $ressalvas = VereditoFonte::ressalvas(array_map(
            fn (array $i) => [(string) $i['fonte'], $i['status'] ?? null],
            $this->itens,
        ));

        if ($ressalvas !== []) {
            $mail->line(Blocos::ressalvas($ressalvas));
        }

        if ($anexou) {
            $mail->line($documentos === 1
                ? 'O **documento** vai anexo a este e-mail.'
                : 'Os **'.$documentos.' documentos** vão anexos a este e-mail, num único arquivo ZIP.');
        }

        // 🔴 Duas afirmações, e as duas precisam estar aqui: o estorno da tentativa que falhou
        // continua com ele, e esta entrega não foi cobrada. Só a segunda soaria evasiva sobre o
        // dinheiro que ele viu voltar.
        $mail->line($this->estornado !== null && $this->estornado > 0
            ? 'Você **não precisou fazer nada e não pagou por esta entrega**: o estorno de '
                .'**'.\App\Support\Dinheiro::brl($this->estornado).'** feito na consulta original '
                .'continua no seu saldo, e a emissão de agora saiu por nossa conta.'
            : 'Você **não precisou fazer nada e não foi cobrado de novo**, esta entrega saiu por '
                .'nossa conta.')
            ->action('Ver resultado', route('app.consulta.lote.show', $this->loteId));

        return $mail;
    }

    /** @param array{documento: ?string, fonte: string, status: ?string} $item */
    private function valorDaLinha(array $item): string
    {
        // Formatado: quem lê é o dono do documento, e `00764859943` não é como ninguém lê o
        // próprio CPF.
        $bruto = trim((string) ($item['documento'] ?? ''));
        $documento = $bruto !== '' ? \App\Support\Documento::formatar($bruto) : '-';
        $status = $item['status'] ?? null;

        if ($status === null || trim($status) === '') {
            return $documento;
        }

        return VereditoFonte::linhaComRessalva((string) $item['fonte'], $status).' · '.$documento;
    }
}
