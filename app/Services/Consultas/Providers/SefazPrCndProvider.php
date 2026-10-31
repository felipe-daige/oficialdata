<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\CapSolver;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Support\Documento;
use App\Support\ProxyResidencial;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * CND estadual do PARANÁ pelo portal CDW da SEFA-PR — a melhor API de UF nenhuma, e o pior captcha.
 *
 * Contrato medido em 2026-10-31 por GET público em bundle JS, sem um POST:
 * `docs/provedores/sefaz-pr/certidao-debitos.md`.
 *
 * 🟢 **A API é JSON de ponta a ponta**, com envelope `ack`, dedup por booleano (`novaCertidao`),
 * endpoint próprio para o desfecho Positiva e `429` com `x-ratelimit-reset` dizendo a cadência —
 * a origem informa o ritmo em vez de nos deixar adivinhar, ao contrário de MT.
 *
 * 🔴 **E o captcha é o mais caro do catálogo: reCAPTCHA Enterprise v3, por score.** O shell SPA não
 * mostra captcha porque ele é invisível: o bundle registra `VueReCaptcha` com `useEnterprise: true`
 * e a view chama `executeRecaptcha('CDWPORTAL_automatica')`. O token vai no header
 * `authorization` do POST.
 *
 * 🔴 **O token sai SEM proxy, e não por escolha: a nossa saída residencial recusa `.gov.br`.**
 * Medido em 31/10/2026 — `CONNECT tunnel failed, 403` em todo host `.gov.br`, enquanto `.jus.br` e
 * `.org` passam. O portal do PR é `.gov.br`, então não existe caminho residencial para ele hoje.
 *
 * ⚠️ **E a premissa que motivava o residencial era extrapolação minha.** A reprovação de token de
 * datacenter foi medida no Projudi do **TJPR**, que é `.jus.br`; nunca foi medida neste portal. Se
 * o `createAssessment` do CDW também reprovar, o sintoma será token recusado — desfecho `retry`,
 * nunca veredito — e aí **falta egresso, não código**: `exige_residencial` força o caminho pelo
 * proxy no dia em que houver uma saída que alcance `.gov.br`.
 *
 * 🔴 **O portal é ASSÍNCRONO**: a resposta traz `tokenRequisicao` e o front espera por `socket.io`.
 * Para nós é **polling** no mesmo `tokenRequisicao` — o campo existe no corpo de entrada
 * exatamente para isso. Repetir o pedido SEM o token abriria requisição nova na origem.
 *
 * ⚠️ **Nenhum desfecho foi medido**: não houve POST. Os nomes de campo da resposta vêm do bundle, e
 * o que a origem devolve de fato só o primeiro ato dirá — em GO, BA, MS, MT e MA as primeiras
 * leituras do documento estavam TODAS erradas, e em MA uma delas inventou um número. Toda tela não
 * reconhecida é `retry`, nunca "nada consta".
 */
class SefazPrCndProvider implements ConsultaProvider
{
    public function __construct(private CapSolver $captcha = new CapSolver) {}

    public function nome(): string
    {
        return 'sefaz_pr_cnd';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $tipo = strtolower(trim((string) ($params['tipo'] ?? 'cnpj')));
        $documento = Documento::normalizar((string) ($params['documento'] ?? ''));

        if (! in_array($tipo, ['cnpj', 'cpf'], true) || $documento === '') {
            return $this->falha('fatal', 400, 'A certidão da SEFA-PR precisa de CNPJ ou CPF.');
        }

        // 🔴 **A saída residencial NÃO serve ao PR, e isso foi medido em 31/10/2026.** O nosso
        // fornecedor recusa tunelar `.gov.br` — `CONNECT tunnel failed, 403` em todo host do
        // domínio, enquanto `.jus.br` e `.org` passam. O portal do PR é `.gov.br`, então o token e
        // o pedido saem DIRETO, e o token é `ProxyLess`.
        //
        // ⚠️ Isso é contingência, não escolha: a reprovação de token de datacenter que motivou o
        // caminho residencial foi medida no Projudi do **TJPR** (`.jus.br`), e extrapolá-la para
        // este portal era suposição minha. Se o `createAssessment` do CDW também reprovar, o
        // sintoma é `ack:false`/token recusado — desfecho `retry`, nunca veredito — e aí falta
        // EGRESSO, não código. Ligar `exige_residencial` força o caminho pelo proxy, para o dia em
        // que houver uma saída que alcance `.gov.br`.
        $sessao = 'sefaz-pr-'.substr(hash('sha256', $documento.now()->format('YmdH')), 0, 10);
        $residencial = (bool) config('consultas.providers.sefaz_pr.exige_residencial', false);
        $egresso = $residencial ? ProxyResidencial::campos($sessao) : null;

        if ($residencial && $egresso === null) {
            return $this->falha('retry', 0,
                'A certidão do Paraná está configurada para exigir saída residencial, que não está disponível.');
        }

        $custo = (float) config('consultas.providers.sefaz_pr.custo_captcha', 0.02);
        $token = $this->captcha->resolverRecaptchaV3Enterprise(
            (string) config('consultas.providers.sefaz_pr.recaptcha_sitekey'),
            (string) config('consultas.providers.sefaz_pr.pagina'),
            (string) config('consultas.providers.sefaz_pr.recaptcha_acao'),
            $egresso ?? [],
        );

        if ($token === null) {
            // Captcha não resolvido é falha NOSSA: `retry`, com o gasto declarado e sem veredito.
            return $this->falha('retry', 0, 'Não conseguimos o token da verificação de segurança da SEFA-PR.',
                price: $custo);
        }

        $cliente = $this->cliente($residencial ? $sessao : '', $token);
        $pedido = ['cpf' => null, 'cnpj' => null, 'tokenRequisicao' => null, 'novaCertidao' => $this->novaCertidao()];
        $pedido[$tipo] = $documento;

        if (($resposta = $this->postar($cliente, 'certidaoAutomatica', $pedido)) === null) {
            return $this->falha('retry', 0, 'O portal da SEFA-PR não respondeu ao pedido da certidão.',
                price: $custo);
        }

        return $this->desfecho($cliente, $resposta, $tipo, $documento, $custo);
    }

    private function desfecho(
        PendingRequest $cliente,
        Response $resposta,
        string $tipo,
        string $documento,
        float $custo,
    ): RespostaProvider {
        // 🔴 A origem DIZ a cadência no header, em vez de nos deixar adivinhar: respeitá-la é o
        // mínimo. `retry`, sem veredito e sem documento.
        if ($resposta->status() === 429) {
            $espera = (int) $resposta->header('x-ratelimit-reset');

            return $this->falha('retry', 429,
                'A SEFA-PR limitou a cadência de pedidos'
                    .($espera > 0 ? " e pede {$espera} s de espera." : '.'),
                price: $custo, origemRespondeu: true);
        }

        // 🔴🔴 A origem nos identificou como automação e RECUSOU, com essas palavras. Medido em
        // 31/10/2026, no 3º ato: `403` e "seu computador ou rede pode estar enviando consultas
        // automatizadas". Isto NÃO é falha transitória, e tratar como tal faz a fonte martelar a
        // origem gastando um token por tentativa. Quem vê esta mensagem decide se a frente
        // continua — não é ajuste de código.
        if ($this->recusadoComoAutomacao($resposta)) {
            return $this->falha('retry', $resposta->status(),
                'A SEFA-PR recusou o pedido identificando nosso acesso como automatizado. '
                    .'Não é falha transitória: repetir só gasta token. '
                    .'Mensagem da origem: "'.$this->mensagemDaOrigem($resposta).'"',
                price: $custo, origemRespondeu: true);
        }

        if ($resposta->json('ack') === false || $resposta->failed()) {
            return $this->falha('retry', $resposta->status(),
                $this->mensagemDaOrigem($resposta) ?: 'A SEFA-PR recusou o pedido da certidão.',
                price: $custo, origemRespondeu: true);
        }

        // Dedup da origem: já existem certidões no prazo e ela as lista em vez de emitir.
        if (is_array($lista = $resposta->json('listaCertidao')) && $lista !== []) {
            return $this->comCertidao($cliente, (array) ($lista[0] ?? []), $tipo, $documento, $custo, vigente: true);
        }

        if (is_array($certidao = $resposta->json('certidao')) && $certidao !== []) {
            return $this->comCertidao($cliente, $certidao, $tipo, $documento, $custo, vigente: false);
        }

        // Assíncrono: a origem devolve o protocolo e nós voltamos no MESMO `tokenRequisicao`.
        if (is_string($protocolo = $resposta->json('tokenRequisicao')) && $protocolo !== '') {
            return $this->aguardar($cliente, $protocolo, $tipo, $documento, $custo);
        }

        return $this->falha('retry', $resposta->status(),
            $this->mensagemDaOrigem($resposta) ?: 'A SEFA-PR respondeu num formato não reconhecido.',
            price: $custo, origemRespondeu: true);
    }

    /**
     * Espera o processamento, consultando o MESMO protocolo.
     *
     * 🔴 Repetir o pedido **sem** `tokenRequisicao` abriria requisição NOVA na origem — é o campo
     * que separa "pergunte de novo" de "peça outra vez". Teto de voltas e de espera são NOSSOS.
     */
    private function aguardar(
        PendingRequest $cliente,
        string $protocolo,
        string $tipo,
        string $documento,
        float $custo,
    ): RespostaProvider {
        $voltas = max((int) config('consultas.providers.sefaz_pr.espera_tentativas', 6), 1);
        $intervalo = max((int) config('consultas.providers.sefaz_pr.espera_intervalo_s', 5), 1);

        for ($volta = 0; $volta < $voltas; $volta++) {
            sleep($intervalo);

            $resposta = $this->postar($cliente, 'certidaoAutomatica', [
                'cpf' => null, 'cnpj' => null, 'tokenRequisicao' => $protocolo, 'novaCertidao' => false,
            ]);

            if ($resposta === null) {
                return $this->falha('retry', 0,
                    "A SEFA-PR abriu a requisição {$protocolo} mas parou de responder.",
                    price: $custo, origemRespondeu: true);
            }

            if (is_array($lista = $resposta->json('listaCertidao')) && $lista !== []) {
                return $this->comCertidao($cliente, (array) ($lista[0] ?? []), $tipo, $documento, $custo, vigente: true);
            }

            if (is_array($certidao = $resposta->json('certidao')) && $certidao !== []) {
                return $this->comCertidao($cliente, $certidao, $tipo, $documento, $custo, vigente: false);
            }

            if (($mensagem = $this->mensagemDaOrigem($resposta)) !== '' && $this->restritiva($mensagem)) {
                return new RespostaProvider('sucesso', $resposta->status(), [
                    'tipo_consulta' => $tipo,
                    'documento' => $documento,
                    'restrita_contribuinte' => true,
                    'mensagem_origem' => $mensagem,
                ], billable: false, price: $custo, origemRespondeu: true);
            }
        }

        return $this->falha('retry', 200,
            "A SEFA-PR não concluiu a requisição {$protocolo} dentro da nossa espera.",
            price: $custo, origemRespondeu: true);
    }

    /**
     * Monta o desfecho a partir da certidão que a origem devolveu, buscando o PDF.
     *
     * @param  array<string, mixed>  $certidao
     */
    private function comCertidao(
        PendingRequest $cliente,
        array $certidao,
        string $tipo,
        string $documento,
        float $custo,
        bool $vigente,
    ): RespostaProvider {
        $numero = $this->texto($certidao, 'numeroCertidao');
        $pdf = $numero !== '' ? $this->baixarPdf($cliente, $numero) : null;

        $raw = array_filter([
            'tipo_consulta' => $tipo,
            'documento' => $documento,
            // ⚠️ Reaproveitar certidão vigente devolve a data de expedição ORIGINAL — foi o que o
            // MS ensinou em 30/10/2026. Quem exigir documento recém-emitido usa `nova_certidao`.
            'reemissao_vigente' => $vigente ?: null,
            'certidao_codigo' => $numero,
            'situacao' => $this->situacao($certidao),
            // 🔴 MEDIDOS no ato de 31/10/2026: os campos são `emissao` e `validade` (não
            // `dataEmissao`/`dataValidade`, que eu havia lido do front), e vêm em ISO 8601 UTC.
            'data_emissao' => $this->dataBr($certidao, 'emissao'),
            'data_validade' => $this->dataBr($certidao, 'validade'),
            'certidao_pdf_base64' => $pdf !== null ? base64_encode($pdf) : null,
            'certidao_pdf_sha256' => $pdf !== null ? hash('sha256', $pdf) : null,
            // 🔴 O ato de 31/10/2026 voltou com veredito e número, mas SEM documento: o
            // `certidaoExportar` recusou o `numeroCertidao`. A marca existe para que ninguém mais
            // adiante trate este desfecho como certidão entregue — e para que o gate do PR não
            // abra enquanto ela aparecer.
            'documento_ausente' => $pdf === null ? true : null,
            // O corpo da origem fica em disco quando falta campo: é o que evita a próxima rodada
            // de adivinhação, que em cinco UFs seguidas saiu errada.
            'resposta_bruta_arquivo' => $pdf === null || $this->texto($certidao, 'dataValidade') === ''
                ? $this->guardarResposta($certidao)
                : null,
        ], fn ($v) => $v !== null && $v !== '');

        return new RespostaProvider('sucesso', 200, $raw,
            billable: false, price: $custo, origemRespondeu: true);
    }

    /**
     * Guarda o objeto `certidao` que a origem devolveu, quando ele não trouxe o que esperávamos.
     *
     * Não é segredo: é a resposta pública sobre o NOSSO alvo. Serve para achar o nome real dos
     * campos sem gastar outro ato — cada ato do PR custa um token de captcha.
     *
     * @param  array<string, mixed>  $certidao
     */
    private function guardarResposta(array $certidao): ?string
    {
        if (! (bool) config('consultas.providers.sefaz_pr.guardar_resposta', true)) {
            return null;
        }

        try {
            $caminho = 'cnd-estadual-desconhecida/pr-'.now()->format('Ymd-His').'.json';
            Storage::disk('local')->put($caminho,
                (string) json_encode($certidao, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

            return $caminho;
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * ⚠️ **HIPÓTESE**: o bundle mostra `tipoCertidao` ao lado de `numeroCertidao`, mas o VALOR que
     * a origem escreve ali não foi visto. O mapa cobre o que se espera e deixa o resto vazio — a
     * fonte então devolve `INDETERMINADO` com o documento anexado, em vez de chutar veredito.
     *
     * @param  array<string, mixed>  $certidao
     */
    private function situacao(array $certidao): string
    {
        $bruto = mb_strtoupper($this->texto($certidao, 'tipoCertidao'));

        return match (true) {
            str_contains($bruto, 'POSITIVA') && str_contains($bruto, 'NEGATIVA') => 'POSITIVA COM EFEITO DE NEGATIVA',
            str_contains($bruto, 'NEGATIVA') => 'NEGATIVA',
            str_contains($bruto, 'POSITIVA') => 'POSITIVA',
            default => '',
        };
    }

    /**
     * Data civil brasileira a partir do ISO 8601 que a origem manda.
     *
     * 🔴 **A conversão é para `America/Sao_Paulo` porque validade de certidão é DIA CIVIL, não
     * instante UTC.** A `validade` medida veio `2027-02-28T03:00:00.000Z`, que é exatamente
     * meia-noite em Brasília — nesse padrão UTC e São Paulo coincidem, e formatar em UTC acertaria.
     * A conversão existe para o instante ANTES disso: `02:00Z` do dia 1º ainda é o dia 28 no
     * Brasil, e ali o UTC erraria o dia. Validade errada numa certidão é defeito grave, então a
     * leitura segue o fuso do documento e não o do servidor.
     *
     * @param  array<string, mixed>  $certidao
     */
    private function dataBr(array $certidao, string $chave): string
    {
        if (($bruto = $this->texto($certidao, $chave)) === '') {
            return '';
        }

        try {
            return Carbon::parse($bruto)->setTimezone('America/Sao_Paulo')->format('d/m/Y');
        } catch (\Throwable $e) {
            report($e);

            return '';
        }
    }

    /**
     * Busca o documento.
     *
     * 🔴 **O ato de 31/10/2026 voltou sem PDF, e a causa mais provável era NOSSA**: a API do PR é
     * JSON de ponta a ponta, e este método só aceitava corpo começando em `%PDF` — um envelope
     * `{"ack":true,"arquivo":"<base64>"}` era descartado em silêncio. Agora os dois formatos são
     * aceitos, e o que não for reconhecido vai para disco em vez de virar "sem documento".
     *
     * ⚠️ Segue **HIPÓTESE** qual id o endpoint espera: o `numeroCertidao` com o traço foi o que
     * falhou, então tentamos também sem a pontuação. O objeto da origem não traz outro id.
     */
    private function baixarPdf(PendingRequest $cliente, string $numero): ?string
    {
        foreach (array_unique([$numero, preg_replace('/\D+/', '', $numero)]) as $id) {
            if ((string) $id === '') {
                continue;
            }

            try {
                $resposta = $cliente->get($this->url('certidao/v1/certidaoExportar/'.rawurlencode((string) $id).'/arquivo'));
            } catch (\Throwable $e) {
                report($e);

                continue;
            }

            if (($pdf = $this->pdfDaResposta($resposta)) !== null) {
                return $pdf;
            }

            $this->guardarExportacao((string) $id, $resposta);
        }

        return null;
    }

    /** Aceita o PDF cru ou embrulhado em JSON, que é como o resto desta API conversa. */
    private function pdfDaResposta(Response $resposta): ?string
    {
        $corpo = $resposta->body();

        if (str_starts_with($corpo, '%PDF')
            || str_contains((string) $resposta->header('Content-Type'), 'application/pdf')) {
            return $corpo;
        }

        foreach (['arquivo', 'arquivoBase64', 'conteudo', 'pdf', 'base64', 'documento'] as $campo) {
            $valor = $resposta->json($campo);

            if (is_string($valor) && trim($valor) !== '') {
                $cru = base64_decode(preg_replace('#^data:[^;]+;base64,#i', '', trim($valor)) ?? '', true);

                if (is_string($cru) && str_starts_with($cru, '%PDF')) {
                    return $cru;
                }
            }
        }

        return null;
    }

    /** O que o `certidaoExportar` devolveu quando não era documento — para o próximo ato ler. */
    private function guardarExportacao(string $id, Response $resposta): void
    {
        if (! (bool) config('consultas.providers.sefaz_pr.guardar_resposta', true)) {
            return;
        }

        try {
            Storage::disk('local')->put(
                'cnd-estadual-desconhecida/pr-exportar-'.now()->format('Ymd-His').'-'.substr(md5($id), 0, 6).'.txt',
                'id='.$id.' http='.$resposta->status()
                    .' content-type='.$resposta->header('Content-Type').PHP_EOL
                    .mb_substr($resposta->body(), 0, 4000));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * A origem está dizendo, em palavras, que nos identificou como automação.
     *
     * 🔴 Medido em 31/10/2026: depois de dois atos bem-sucedidos, o terceiro voltou `403` com
     * *"seu computador ou rede pode estar enviando consultas automatizadas"* — a recusa
     * antiautomação do reCAPTCHA. O provider a reconhece para **dizer a causa certa** e para que
     * ninguém a confunda com indisponibilidade: cada repetição aqui compra um token novo e bate
     * na mesma porta fechada.
     */
    private function recusadoComoAutomacao(Response $resposta): bool
    {
        if ($resposta->successful()) {
            return false;
        }

        $regex = (string) config('consultas.providers.sefaz_pr.recusa_automacao_regex', '');

        return $regex !== '' && preg_match($regex, $this->mensagemDaOrigem($resposta).' '
            .mb_substr($resposta->body(), 0, 600)) === 1;
    }

    private function restritiva(string $mensagem): bool
    {
        $regex = (string) config('consultas.providers.sefaz_pr.restrita_regex', '');

        return $regex !== '' && preg_match($regex, $mensagem) === 1;
    }

    private function mensagemDaOrigem(Response $resposta): string
    {
        foreach (['mensagem', 'message', 'systemMessage', 'erro'] as $campo) {
            if (is_string($valor = $resposta->json($campo)) && trim($valor) !== '') {
                return mb_substr(trim($valor), 0, 220);
            }
        }

        return '';
    }

    /** @param  array<string, mixed>  $dados */
    private function texto(array $dados, string $chave): string
    {
        return is_scalar($valor = $dados[$chave] ?? null) ? trim((string) $valor) : '';
    }

    private function novaCertidao(): bool
    {
        return (bool) config('consultas.providers.sefaz_pr.nova_certidao', false);
    }

    private function cliente(string $sessao, string $token): PendingRequest
    {
        $cliente = Http::timeout((int) config('consultas.providers.sefaz_pr.timeout', 60))
            ->asJson()
            ->acceptJson()
            ->withHeaders([
                // O token do reCAPTCHA viaja no `authorization`, como o bundle do portal faz.
                'authorization' => $token,
                // Identificação honesta, não disfarce — a lição que MT cobrou em 31/10/2026.
                'User-Agent' => (string) config('consultas.providers.sefaz_pr.user_agent',
                    'OficialData/1.0 (+https://oficialdata.com.br)'),
            ]);

        // 🔴 MESMO egresso do token, senão a origem recusa por reputação do IP. Com `$sessao`
        // vazia o pedido sai direto, que é o caso do PR enquanto a residencial não alcançar
        // `.gov.br` — ver o comentário em `consultar()`.
        if ($sessao !== '' && ($proxy = ProxyResidencial::url($sessao)) !== null) {
            $cliente = $cliente->withOptions(['proxy' => $proxy]);
        }

        return $cliente;
    }

    /** @param  array<string, mixed>  $corpo */
    private function postar(PendingRequest $cliente, string $operacao, array $corpo): ?Response
    {
        try {
            return $cliente->post($this->url('certidao/v1/'.$operacao), $corpo);
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    private function url(string $caminho): string
    {
        return rtrim((string) config('consultas.providers.sefaz_pr.base',
            'https://cdwfazenda.paas.pr.gov.br/cdwportal'), '/').'/'.ltrim($caminho, '/');
    }

    private function falha(string $status, int $http, string $mensagem, float $price = 0.0, ?bool $origemRespondeu = null): RespostaProvider
    {
        return new RespostaProvider($status, $http, [], $mensagem,
            billable: false, price: $price, origemRespondeu: $origemRespondeu);
    }
}
