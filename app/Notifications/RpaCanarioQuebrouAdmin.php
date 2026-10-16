<?php

namespace App\Notifications;

use App\Notifications\Channels\TelegramChannel;
use App\Services\Consultas\Cndt\CndtOrigem;
use App\Services\Rpa\CndtDisponibilidade;
use App\Services\Rpa\RpaDisponibilidade;
use App\Support\Mail\Blocos;
use App\Support\ProxyResidencial;
use App\Support\Telegram\Mensagem;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Avisa o OPERADOR que o canário da camada RPA reprovou um portal — e QUAL das três causas foi.
 *
 * O ponto do aviso é o que a máquina NÃO decide. Só que a ação depende da causa, e mandar a errada
 * custa a manhã de quem lê: forma alterada é diff de seletor (ou de contrato, na CNDT); acesso
 * caído é conferir conectividade e IP de saída; captcha é decisão de produto. Enquanto a forma não
 * é corrigida, a fonte não deve vender — quebra de layout descoberta pelo cliente custa emolumento
 * gasto e resultado errado.
 */
class RpaCanarioQuebrouAdmin extends Notification implements ShouldQueue
{
    use Concerns\RetentaAvisoOperacional, Queueable;

    /** @param list<string> $quebradas */
    public function __construct(
        public string $alvo,
        public string $codigo,
        public array $quebradas,
        public string $versaoSeletores,
        public string $comprovante = '',
    ) {}

    public function via(object $notifiable): array
    {
        // Telegram entra ao LADO do e-mail, nunca no lugar: o e-mail é o documento com a causa e o
        // passo a passo; o Telegram é o cutucão que faz o operador abrir o e-mail agora, e não à
        // tarde. Laravel enfileira um job por canal; falha do push retenta sem repetir e-mail.
        return ['mail', TelegramChannel::class];
    }

    /**
     * Códigos em que a origem NÃO respondeu: não há seletor nosso a corrigir.
     *
     * 🔴 Os da CNDT entraram em 2026-09-07. Sem eles, `ORIGEM_INALCANCAVEL` — um timeout de proxy —
     * caía no ramo `default` e o e-mail AFIRMAVA "a forma do portal mudou", com o TST intacto. O
     * operador recebeu isso por dois dias.
     */
    private function origemFora(): bool
    {
        return self::codigoDeAcesso($this->codigo);
    }

    /** {@see self::origemFora()} sem instância, para quem só tem o código na mão. */
    public static function codigoDeAcesso(string $codigo): bool
    {
        return in_array(
            $codigo,
            [
                ...RpaDisponibilidade::CODIGOS_INDISPONIVEL,
                ...RpaDisponibilidade::CODIGOS_SEM_RESPOSTA,
                ...CndtOrigem::CODIGOS_ACESSO,
            ],
            true,
        );
    }

    /**
     * Forma/contrato alterado — o único ramo em que há artefato NOSSO a corrigir.
     *
     * 🔴 A lista é a MESMA que abre o disjuntor na primeira falha, e por isso é lida de lá em vez
     * de copiada: as duas respondem à mesma pergunta ("isto é conserto de mão humana?"), e uma
     * cópia divergiria no primeiro código novo — degradando a fonte sem dizer ao operador o que
     * consertar, ou o contrário.
     */
    private function formaMudou(): bool
    {
        return self::codigoDeForma($this->codigo);
    }

    /** {@see self::formaMudou()} sem instância. */
    public static function codigoDeForma(string $codigo): bool
    {
        return in_array($codigo, CndtDisponibilidade::CODIGOS_LAYOUT, true);
    }

    /**
     * O passo a passo, que é o motivo de o e-mail existir.
     *
     * 🔴 A CNDT deixou de ter seletor em 2026-09-05: o TST virou API JSON e o fluxo é HTTP puro em
     * `CndtOrigem`. Mandar procurar `docker/rpa/seletores.json` ali é mandar abrir um arquivo que
     * não descreve mais a fonte.
     */
    private function oQueFazer(): string
    {
        return self::acaoPara($this->alvo, $this->codigo);
    }

    /**
     * O passo a passo por (alvo, código), sem instância.
     *
     * 🔴 Público porque o `rpa:canario` abre uma PENDÊNCIA no kanban do admin com a mesma causa que
     * mandou por e-mail (2026-09-08). Uma segunda tabela de "código → o que fazer" divergiria da
     * primeira no primeiro código novo, e as duas estariam mandando o operador a lugares diferentes.
     */
    public static function acaoPara(string $alvo, string $codigo, bool $curta = false): string
    {
        // 🔴 O alvo importa TAMBÉM no ramo de acesso. Enquanto não importava, a pendência do ONR
        // mandava conferir `RPA_CNDT_VIA_PROXY_RESIDENCIAL` — env de outra fonte, que não muda nada
        // no ONR. Só apareceu quando o texto foi renderizado e lido (2026-09-08).
        $cndt = str_contains($alvo, 'CNDT');

        [$acao, $porque] = match (true) {
            // 🔴 Vem ANTES do ramo de acesso porque se parece com ele e não é: ninguém respondeu,
            // mas quem recusou foi a NOSSA saída paga, não a origem. Em 2026-09-18 o texto de
            // acesso mandou conferir o TST e o IP — os dois intactos — enquanto o que faltava era
            // tráfego. Ação errada custa a manhã do operador.
            $codigo === ProxyResidencial::RECUSA_SEM_SALDO => [
                'Recarregar o tráfego do proxy residencial (IPRoyal).',
                'A origem não foi consultada: a saída recusou antes, com `402 Payment Required`. '
                    .'Nenhum nó, espera ou deploy muda isso — só a recarga. As fontes que dependem '
                    .'dessa saída voltam sozinhas na primeira chamada que passar.',
            ],

            // 🔴 Manutenção DECLARADA e portal mudo não são a mesma coisa, e pedem conferências
            // diferentes: uma se lê no aviso do órgão, a outra se mede na conexão. O texto único
            // mandava procurar aviso de manutenção diante de um simples `TIMEOUT`.
            in_array($codigo, RpaDisponibilidade::CODIGOS_INDISPONIVEL, true) => [
                'A origem declarou manutenção. Conferir o aviso do órgão e esperar.',
                'É declaração deles, não medição nossa — não há artefato nosso a corrigir.',
            ],

            self::codigoDeAcesso($codigo) => $cndt
                ? [
                    'Conferir se a origem está no ar e por qual IP estamos saindo.',
                    '`RPA_CNDT_VIA_PROXY_RESIDENCIAL` liga e desliga a saída residencial sem deploy. '
                        .'Quando voltar, rodar `rpa:canario` para provar que só a disponibilidade tinha '
                        .'caído, e não a forma.',
                ]
                : [
                    'Conferir se o portal está no ar — ele não respondeu.',
                    'Não há seletor nosso a corrigir. Quando voltar, rodar `rpa:canario` para provar '
                        .'que só a disponibilidade tinha caído, e não a forma.',
                ],

            $codigo === 'CAPTCHA_VISIVEL' => [
                'A origem passou a exibir captcha e a fonte parou de propósito.',
                'Resolver captcha não é o nosso caminho: é decisão de produto, não conserto.',
            ],

            self::codigoDeForma($codigo) => $cndt
                ? [
                    'Comparar a resposta da origem com o contrato e corrigir `app/Services/Consultas/Cndt/CndtOrigem.php`.',
                    'O contrato medido está em `docs/provedores/tst/cndt-tst.md` §4. A CNDT não tem '
                        .'seletor desde 2026-09-05 — é API JSON, não navegador.',
                ]
                : [
                    'Abrir o comprovante arquivado, comparar com a medição anterior e atualizar `docker/rpa/seletores.json`.',
                    'Os seletores vivem num arquivo só justamente para esta correção ser um diff de '
                        .'dados, não uma caça a string no código.',
                ],

            default => [
                'Conferir o código no log do canário antes de mexer na integração.',
                'Este desfecho não diz por si qual das causas foi.',
            ],
        };

        // A curta vai para o kanban, que é fila; a longa para o e-mail, que é documento.
        return $curta ? $acao : 'O que fazer: '.$acao.' '.$porque;
    }

    public function toMail(object $notifiable): MailMessage
    {
        // 🔴 São TRÊS causas, e mandar a errada custa a manhã do operador: em 2026-08-22 o portal
        // simplesmente não respondeu (`TIMEOUT`) e o e-mail mandou caçar diff em `seletores.json`,
        // onde nada tinha mudado. Captcha, origem fora e forma alterada pedem ações diferentes.
        $captcha = $this->codigo === 'CAPTCHA_VISIVEL';
        $origemFora = $this->origemFora();

        $cor = match (true) {
            $captcha => '#dc2626',
            $origemFora => Blocos::AMBAR,
            default => Blocos::NAVY,
        };

        $etiqueta = match (true) {
            $captcha => 'Ação necessária',
            $origemFora => 'Origem sem resposta',
            default => 'Canário do RPA',
        };

        $assunto = match (true) {
            $captcha => "[AÇÃO] Canário do RPA acusou {$this->alvo}",
            $origemFora => "[OficialData] {$this->alvo} não respondeu",
            default => "[OficialData] Canário do RPA acusou {$this->alvo}",
        };

        $abertura = match (true) {
            $captcha => 'O portal está **exibindo o reCAPTCHA**. O robô detectou, avisou e parou — resolver '
                .'captcha não é o nosso caminho. Enquanto durar, nenhum pedido sai por aqui.',
            $origemFora => 'O portal **não respondeu**. Não é a forma dele que mudou, e não há artefato '
                .'nosso a corrigir: ou a origem está fora, ou ela não está falando com o nosso IP de '
                .'saída. O disjuntor tira a fonte da venda sozinho e volta a liberá-la assim que uma '
                .'chamada passar — não é preciso mexer em nada para ela voltar.',
            $this->formaMudou() => 'A **forma** do portal mudou: um campo de que o fluxo depende sumiu ou '
                .'mudou de atributo. O canário valida forma, não valor — então isto NÃO significa que uma '
                .'consulta deu resultado errado; significa que a próxima daria.',
            default => 'O canário reprovou por um código que não é captcha, nem origem fora, nem forma '
                .'alterada. O que ele mediu está na ficha abaixo — ler antes de mexer em qualquer coisa.',
        };

        $oQueFazer = $this->oQueFazer();

        $mail = Blocos::comEtiqueta(new MailMessage, $etiqueta, $cor);

        $mail->subject($assunto)
            ->greeting($origemFora
                ? "O {$this->alvo} não respondeu ao canário."
                : "O canário do {$this->alvo} não passou.")
            ->line($abertura)
            ->line(Blocos::ficha(array_filter([
                'Alvo' => $this->alvo,
                'Código' => $this->codigo,
                'Checagens quebradas' => $this->quebradas === [] ? null : implode(', ', $this->quebradas),
                // Origem fora não devolve versão nenhuma — mostrar `?` só dá ao operador um campo
                // para investigar que não existe.
                'Versão dos seletores' => in_array($this->versaoSeletores, ['', '?'], true) ? null : $this->versaoSeletores,
                'Comprovante arquivado' => $this->comprovante === '' ? null : $this->comprovante,
            ]), 'Ocorrência'))
            ->line($oQueFazer);

        return $mail;
    }

    public function toTelegram(object $notifiable): Mensagem
    {
        $captcha = $this->codigo === 'CAPTCHA_VISIVEL';
        $origemFora = $this->origemFora();

        $etiqueta = match (true) {
            $captcha => '🔴 Ação necessária',
            $origemFora => '🟡 Origem sem resposta',
            default => '🔵 Canário do RPA',
        };

        $abertura = match (true) {
            $captcha => 'O portal está exibindo reCAPTCHA. O robô parou. Enquanto durar, nenhum pedido sai por aqui.',
            $origemFora => 'O portal não respondeu — origem fora ou saída bloqueada, não há artefato nosso a corrigir. O disjuntor tira a fonte da venda e a devolve sozinho.',
            $this->formaMudou() => 'A forma do portal mudou: um campo do fluxo sumiu ou trocou de atributo. Nenhuma consulta saiu errada ainda — a próxima sairia.',
            default => 'O canário reprovou por um código que não é captcha, origem fora nem forma alterada. Ler a ficha antes de mexer.',
        };

        $msg = Mensagem::make(
            $origemFora ? "{$this->alvo} não respondeu" : "Canário acusou {$this->alvo}",
            $etiqueta,
        );

        $msg->linha($abertura)->ficha([
            'Código' => $this->codigo,
            'Checagens quebradas' => $this->quebradas === [] ? null : implode(', ', $this->quebradas),
            'Versão dos seletores' => in_array($this->versaoSeletores, ['', '?'], true) ? null : $this->versaoSeletores,
            'Comprovante' => $this->comprovante === '' ? null : $this->comprovante,
        ]);

        // O Telegram é o cutucão: manda a MESMA ação do e-mail, sem a marcação de markdown.
        return $msg->linha(str_replace(['`', 'O que fazer: '], '', $this->oQueFazer()));
    }
}
