<?php

namespace App\Notifications;

use App\Support\CertidaoBadge;
use App\Support\Mail\Blocos;
use App\Support\Mail\KitDocumentos;
use App\Support\Mail\VereditoFonte;
use App\Support\NomeFonte;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;

/**
 * "Sua consulta está pronta" — a ENTREGA do lote síncrono, com o kit de documentos anexo.
 *
 * 🔴 Por que existe: o lote síncrono não mandava e-mail NENHUM. As fontes que acabam na hora
 * (CND Federal, CNDT, MPF, STJ, CEIS, CNEP, PGFN…) emitem um PDF cada — o lote 516 fechou com
 * ONZE — e todos ficavam só na tela. Quem rodou a consulta, fechou o navegador e precisou do
 * documento depois tinha de voltar ao sistema e baixar fonte por fonte. As assíncronas (certidão,
 * Pesquisa Prévia) já avisavam por e-mail; a consulta que entregou tudo na hora era a única sem
 * comprovante na caixa de entrada.
 *
 * 🔴 UM e-mail por LOTE, nunca um por fonte: um kit de 11 fontes viraria 11 e-mails no mesmo
 * minuto. Por isso o anexo é um ZIP — 11 anexos soltos são um estorvo para arquivar, e o ZIP
 * carrega o nome do lote.
 *
 * 🔴 NÃO substitui os avisos das assíncronas. Fonte de duas etapas fecha o lote em `EM_EMISSAO` e
 * entrega horas depois: aqui ela aparece como PENDENTE, e quem avisa que ficou pronta é a
 * `CertidaoProntaNotification`. Prometer o documento de quem ainda não emitiu seria mentir no
 * assunto do e-mail.
 *
 * Payload só com escalares/arrays — a notificação é serializada na fila.
 */
class ConsultaConcluidaNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Teto de fichas no corpo.
     *
     * 🔴 O Gmail CORTA a mensagem em ~102 KB e esconde o resto atrás de "ver mensagem completa" —
     * junto com o botão e o rodapé. O lote 516 tem 15 alvos e rendeu 154 KB: o e-mail chegaria
     * truncado ao vivo. Acima do teto o corpo vira resumo e o detalhe fica na consulta (e no kit).
     */
    private const MAX_ALVOS_DETALHADOS = 6;

    /**
     * @param  list<array{nome: string, documento: ?string, fontes: list<array{chave: string, status: ?string, arquivo: ?string}>}>  $alvos
     */
    public function __construct(
        public int $loteId,
        public array $alvos = [],
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        [$total, $irregulares, $pendentes, $comVeredito] = $this->contagem();
        $limpo = $irregulares === 0;

        // 🔴 O alcance de cada certidão entregue — ver `RessalvaDeLeitura`. De TODOS os alvos, não
        // só dos detalhados: o cartão e o assunto resumem o lote inteiro.
        $ressalvas = VereditoFonte::ressalvas($this->desfechos());

        // 🔴 Sem NENHUMA fonte de veredito, não há o que declarar limpo. Um lote só de fontes de
        // dado (ficha investigativa, veículos, marcas) anunciando **"Nada consta"** afirmaria uma
        // regularidade que fonte nenhuma ali certifica — o mesmo erro do "Apontamentos
        // encontrados", só que na direção oposta.
        $semVeredito = $comVeredito === 0;

        $mail = Blocos::comEtiqueta(
            new MailMessage,
            $limpo ? 'Consulta concluída' : 'Apontamentos encontrados',
            $limpo ? Blocos::VERDE : Blocos::NAVY,
        );

        [$anexou, $documentos] = $this->anexarKit($mail);

        $mail->subject($this->assunto($irregulares, $semVeredito, $ressalvas !== []))
            ->greeting('A consulta terminou.')
            ->line($this->aberturaTexto($total, $anexou, $documentos));

        // O veredito é a mensagem do e-mail: fora do corpo do texto, em cartão.
        $consultadas = $total.' '.($total === 1 ? 'fonte consultada' : 'fontes consultadas');

        if ($semVeredito) {
            $mail->line(Blocos::hero(
                (string) $total,
                $total === 1 ? 'Fonte consultada' : 'Fontes consultadas',
                'Consulta de dados: o que a origem respondeu está abaixo'
                    .($anexou ? ', e o documento de cada uma vai no anexo.' : '.'),
                Blocos::NAVY,
            ));
        } else {
            $mail->line(Blocos::hero(
                $limpo ? 'Nada consta' : (string) $irregulares,
                // 🔴 De QUEM, dentro da peça que dá o veredito. Com o nome só no cabeçalho cinza
                // da tabela (10px, caixa alta, cor de legenda), o leitor via "Nada consta" sem
                // saber sobre quem — e um veredito sem dono é a informação que mais dá margem a
                // erro num e-mail que o advogado arquiva e reabre meses depois.
                $this->rotuloDoHero($limpo
                    ? 'Resultado da consulta'
                    : ($irregulares === 1 ? 'Fonte com apontamento' : 'Fontes com apontamento')),
                $limpo
                    // 🔴 "Nada consta" em cartão grande é a frase que se tira do e-mail e se cola
                    // num parecer. Quando alguma certidão tem alcance restrito, o cartão tem de
                    // apontar para ele — senão "nada consta numa comarca" vira "nada consta".
                    ? ($comVeredito === 1
                        ? 'A fonte consultada não apontou irregularidade'
                            .($ressalvas !== [] ? ', dentro do alcance descrito na ressalva abaixo.' : '.')
                        : 'Nenhuma das '.$comVeredito.' fontes de regularidade apontou irregularidade'
                            .($ressalvas !== [] ? ', dentro do alcance de cada uma, descrito nas ressalvas abaixo.' : '.'))
                    : 'De '.$consultadas.'. Veja abaixo quais, e confira o documento de cada uma.',
                $limpo ? Blocos::VERDE : Blocos::VERMELHO,
            ));
        }

        foreach (array_slice($this->alvos, 0, self::MAX_ALVOS_DETALHADOS) as $alvo) {
            $ficha = $this->fichaDoAlvo((array) $alvo);
            if ($ficha !== null) {
                $mail->line($ficha);
            }
        }

        if ($ressalvas !== []) {
            $mail->line(Blocos::ressalvas($ressalvas));
        }

        $ocultos = count($this->alvos) - self::MAX_ALVOS_DETALHADOS;
        if ($ocultos > 0) {
            $mail->line(Blocos::destaque(
                'E mais <strong>'.$ocultos.'</strong> '.($ocultos === 1 ? 'alvo consultado' : 'alvos consultados')
                .' neste lote. O resultado de todos está na consulta'
                .($documentos > 0 ? ', e os documentos vão no anexo.' : '.')
            ));
        }

        // 🔴 O QUE AINDA NÃO CHEGOU precisa estar dito. Sem esta linha, o cliente lê "consulta
        // concluída" com 9 documentos anexos e conclui que o kit está completo — quando a certidão
        // que ele mais queria ainda está sendo emitida pelo tribunal.
        if ($pendentes > 0) {
            $mail->line(Blocos::aviso(
                $pendentes === 1 ? '1 fonte ainda está sendo emitida' : $pendentes.' fontes ainda estão sendo emitidas',
                'Certidões de duas etapas (tribunal e cartório) levam horas para sair. Você recebe um '
                .'e-mail com cada documento assim que o órgão emitir, não é preciso pedir de novo.',
                'atencao',
            ));
        }

        $mail->action('Ver a consulta completa', url(route('app.consulta.lote.show', $this->loteId, false)));

        $mail->line($anexou
            ? 'Os documentos também ficam no seu **Meus Arquivos**, junto ao resultado da consulta.'
            : 'Os documentos ficam no seu **Meus Arquivos**, junto ao resultado da consulta.')
            // A rota canônica: `/app/configuracoes` responde 301 e um redirect no e-mail é um salto a mais
            // (e alguns clientes de e-mail nem seguem).
            ->line(Blocos::preferenciasResumo(url(route('app.configuracoes', [], false))))
            ->salutation('Aviso automático · OficialData');

        return $mail;
    }

    /**
     * O assunto abre pelo ALVO.
     *
     * 🔴 O nome vinha no fim — `Consulta concluída · nada consta · HIDRATOP COMERCIO DE...` — e a
     * caixa de entrada corta a linha antes de chegar nele, ainda mais no celular. Quem recebe
     * vários avisos via uma pilha de "Consulta concluída" idênticos e tinha de abrir um a um para
     * saber de quem era. O que distingue um e-mail do outro é o alvo; o veredito vem logo depois,
     * e de novo no cartão grande do corpo.
     */
    /**
     * O rótulo do cartão: o NOME do alvo quando o lote tem um só, senão a legenda genérica.
     *
     * Com vários alvos, nomear um faria o veredito do cartão parecer ser só dele — e o cartão
     * resume o LOTE inteiro.
     */
    private function rotuloDoHero(string $padrao): string
    {
        if (count($this->alvos) !== 1) {
            return $padrao;
        }

        $nome = trim((string) ($this->alvos[0]['nome'] ?? ''));

        if ($nome === '') {
            return $padrao;
        }

        // O CNPJ vem junto: é o que desempata homônimo e é o que o advogado copia para a petição.
        // Com ele aqui, a IDENTIDADE inteira mora na peça que dá o veredito.
        $documento = trim((string) ($this->alvos[0]['documento'] ?? ''));

        return $documento !== '' ? $nome.' · '.$documento : $nome;
    }

    private function assunto(int $irregulares, bool $semVeredito, bool $comRessalva = false): string
    {
        $alvo = count($this->alvos) === 1 ? trim((string) ($this->alvos[0]['nome'] ?? '')) : '';

        // Com vários alvos, escolher um faria o e-mail parecer ser só dele.
        $quem = $alvo !== '' ? $alvo : count($this->alvos).' alvos consultados';

        if ($semVeredito) {
            // "nada consta" no ASSUNTO é a afirmação mais lida do e-mail — e a que menos se pode
            // fazer sobre um lote onde nenhuma fonte certifica regularidade.
            return $quem.' · consulta concluída';
        }

        return $quem.' · '.($irregulares > 0
            ? $irregulares.' '.($irregulares === 1 ? 'apontamento' : 'apontamentos')
            // "(com ressalvas)" e não o texto delas: o assunto é cortado na caixa de entrada. Basta
            // para quem só lê a lista não arquivar "nada consta" como resposta completa.
            : ($comRessalva ? 'nada consta (com ressalvas)' : 'nada consta'));
    }

    private function aberturaTexto(int $total, bool $anexou, int $documentos): string
    {
        // ⚠️ SEM o nome do alvo aqui de propósito. Ele já abre o assunto e encabeça o cartão de
        // resultado; repetido numa terceira linha antes do cartão, empurra a frase para duas
        // linhas e a razão social longa vira ruído em vez de identidade.
        $base = 'Consultamos '.$total.' '.($total === 1 ? 'fonte oficial' : 'fontes oficiais').'. ';

        if (! $anexou) {
            return $base.'O resultado já está na sua conta.';
        }

        // 🔴 Kit truncado precisa DIZER que é parcial. Um ZIP com 40 de 162 documentos, anunciado
        // como "os documentos", faz o cliente arquivar o anexo e acreditar que tem tudo.
        $parcial = $documentos >= KitDocumentos::MAX_DOCUMENTOS;

        if ($parcial) {
            return $base.'Os **'.$documentos.' primeiros documentos** vão anexos a este e-mail, num '
                .'único arquivo ZIP; os demais estão no Meus Arquivos.';
        }

        // 🔴 A frase tem de casar com o que foi anexado de verdade. Documento único vai SOLTO
        // (ver `KitDocumentos::anexar()`), e prometer ZIP faria o cliente procurar um arquivo que
        // não está lá — ou pior, achar que o anexo veio corrompido.
        return $base.($documentos === 1
            ? 'O **documento** vai anexo a este e-mail.'
            : 'Os **'.$documentos.' documentos** vão anexos a este e-mail, num único arquivo ZIP.');
    }

    /**
     * Totais que sustentam o assunto e o cartão.
     *
     * @return array{0:int,1:int,2:int,3:int} [fontes, irregulares, pendentes, com veredito]
     */
    private function contagem(): array
    {
        $total = 0;
        $irregulares = 0;
        $pendentes = 0;
        $comVeredito = 0;

        foreach ($this->alvos as $alvo) {
            foreach ((array) ($alvo['fontes'] ?? []) as $fonte) {
                $total++;
                $label = $this->badge((array) $fonte)['label'] ?? null;

                if ($label !== null) {
                    $comVeredito++;
                }
                if ($label === 'Irregular') {
                    $irregulares++;
                }
                if ($label === CertidaoBadge::STATUS_EM_ANDAMENTO) {
                    $pendentes++;
                }
            }
        }

        return [$total, $irregulares, $pendentes, $comVeredito];
    }

    /**
     * O veredito da fonte — ou `null` quando ela não emite veredito nenhum. A regra mora em
     * {@see VereditoFonte}, compartilhada com a entrega diferida.
     *
     * @param  array{chave?: string, status?: ?string}  $fonte
     * @return array{label: string, hex: string}|null
     */
    private function badge(array $fonte): ?array
    {
        return VereditoFonte::badge((string) ($fonte['chave'] ?? ''), $fonte['status'] ?? null);
    }

    /**
     * Todos os pares (chave, status) do lote.
     *
     * @return list<array{0: string, 1: ?string}>
     */
    private function desfechos(): array
    {
        $pares = [];

        foreach ($this->alvos as $alvo) {
            foreach ((array) ($alvo['fontes'] ?? []) as $fonte) {
                $fonte = (array) $fonte;
                $pares[] = [(string) ($fonte['chave'] ?? ''), $fonte['status'] ?? null];
            }
        }

        return $pares;
    }

    /** Uma ficha por alvo: cada fonte com o desfecho que ela devolveu. */
    private function fichaDoAlvo(array $alvo): ?HtmlString
    {
        $fontes = (array) ($alvo['fontes'] ?? []);
        if ($fontes === []) {
            return null;
        }

        $linhas = [];
        foreach ($fontes as $fonte) {
            $fonte = (array) $fonte;
            $chave = (string) ($fonte['chave'] ?? '');
            $linhas[NomeFonte::de($chave)] = VereditoFonte::linhaComRessalva($chave, $fonte['status'] ?? null);
        }

        // Com UM alvo, o cartão logo acima já traz nome e CNPJ: repeti-los aqui faz o leitor ler
        // a mesma identidade duas vezes em três centímetros e procurar a diferença entre elas.
        // A tabela então diz o que ela é — a relação de fontes. Com vários alvos o cabeçalho volta
        // a ser essencial: é ele que separa a tabela de um da tabela do outro.
        if (count($this->alvos) === 1) {
            return Blocos::ficha($linhas, count($linhas) === 1 ? 'Fonte consultada' : 'Fontes consultadas');
        }

        $titulo = trim((string) ($alvo['nome'] ?? '')) ?: 'Alvo consultado';
        $documento = trim((string) ($alvo['documento'] ?? ''));

        return Blocos::ficha($linhas, $documento !== '' ? $titulo.' · '.$documento : $titulo);
    }

    /**
     * Empacota os comprovantes num ZIP e anexa. A mecânica (tetos, dedup de nome, best-effort)
     * mora no {@see KitDocumentos}, que a entrega DIFERIDA usa igual — o cliente que espera o
     * órgão voltar recebe o mesmo pacote de quem foi atendido na hora.
     *
     * @return array{0:bool,1:int} [anexou, quantos documentos]
     */
    private function anexarKit(MailMessage $mail): array
    {
        $paths = [];
        $fontes = [];

        foreach ($this->alvos as $alvo) {
            foreach ((array) ($alvo['fontes'] ?? []) as $fonte) {
                $path = trim((string) (((array) $fonte)['arquivo'] ?? ''));
                $paths[] = $path;
                $fontes[$path] = (string) (((array) $fonte)['chave'] ?? '');
            }
        }

        return KitDocumentos::anexar($mail, $paths, KitDocumentos::nomeDoZip($this->loteId), $this->loteId, $fontes);
    }
}
