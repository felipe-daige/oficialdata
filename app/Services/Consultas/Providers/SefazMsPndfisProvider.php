<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\CapSolver;
use App\Services\Captcha\ImagemEstadual;
use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\DiagnosticoEstadual;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Pdf\TextoPdf;
use App\Services\Consultas\SefazMs\CheckpointApi;
use App\Services\Consultas\SefazMs\CheckpointDownload;
use App\Support\Documento;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * Certidão Tributária da SEFAZ-MS (PNDFIS), pedida DIRETO no portal público.
 *
 * Origem pública, sem login, com captcha de IMAGEM próprio (140×40, texto em minúsculas) — nada de
 * reCAPTCHA de terceiro. Contrato medido em 30/10/2026: `docs/provedores/sefaz-ms/certidao-debitos.md`.
 *
 * 🔴 **São QUATRO passos, e o terceiro é o que emite:**
 *
 *  1. `GET /pndfis/Home/Emissao` → sessão + a imagem em `/pndfis/Captcha/Show`;
 *  2. `POST /pndfis/Home/Validar` → **de graça e sem emitir**: confere o captcha e responde se o
 *     contribuinte JÁ TEM certidão válida (`possuiCertidao`), devolvendo duas chaves;
 *  3. `POST /pndfis/Home/Emissao` com a chave → **é a emissão** (ou a reemissão, ver abaixo);
 *  4. `GET /pndfis/Home/Imprimir?chave=…&solicitacao=…` → o PDF.
 *
 * 🔴 **`possuiCertidao` é dedup DA ORIGEM, e nós obedecemos.** O portal devolve `chavep` (reemitir a
 * certidão que já existe, dentro da validade) e `chave` (gerar uma nova). Pedir nova quando já há
 * uma válida é gerar ato sem necessidade — então aqui o padrão é `chavep`. O comportamento é
 * configurável (`consultas.providers.sefaz_ms.reemitir_vigente`) para o caso de alguém precisar de
 * documento novo de propósito.
 *
 * O captcha custa (OCR comprado, ~R$ 0,01–0,02 por tentativa): `price` leva o que FOI gasto, nunca
 * o preço de venda. Captcha não resolvido é falha NOSSA → `retry`, sem veredito.
 */
class SefazMsPndfisProvider implements ConsultaProvider
{
    /** Observador opcional apenas para piloto privado; não vai para logs ou resultado do alvo. */
    public function __construct(
        private TwoCaptcha $ocr = new TwoCaptcha,
        private ?\Closure $evidenciaCaptcha = null,
        private ?CheckpointDownload $checkpoint = null,
    ) {}

    private ?array $pedidoDownload = null;

    public function nome(): string
    {
        return 'sefaz_ms_pndfis';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        if ($this->checkpoint === null && ($params['somente_um_ato'] ?? false) === true
            && isset($params['pedido_id'])) {
            try {
                $checkpoint = app(CheckpointApi::class)->paraPedido($params);
            } catch (\Throwable) {
                return $this->falha('retry', 0, 'O contexto privado da intenção MS não confere; não iniciamos a emissão.', 0.0);
            }

            return (new self($this->ocr, $this->evidenciaCaptcha, $checkpoint))->consultar($slug, $params);
        }
        if ($this->checkpoint === null) {
            return $this->consultarNovaIntencao($slug, $params);
        }

        try {
            return $this->checkpoint->exclusivo(function (?array $anterior) use ($slug, $params) {
                if ($anterior !== null) {
                    return $this->falha('retry', 0, 'A intenção MS já foi reservada; use somente a recuperação do download.', 0.0);
                }
                $this->pedidoDownload = null;
                $this->checkpoint->salvar(['etapa' => 'RESERVADA']);

                return $this->consultarNovaIntencao($slug, $params);
            });
        } catch (\Throwable) {
            return $this->falha('retry', 0, 'O checkpoint privado MS não está disponível; não repetir emissão.', $this->pedidoDownload['gasto'] ?? 0.0);
        }
    }

    /** Só recupera contexto confirmado; não chama formulário, captcha, validação ou emissão. */
    public function recuperarDownload(): RespostaProvider
    {
        $this->pedidoDownload = null;
        if ($this->checkpoint === null) {
            return $this->falha('retry', 0, 'Não há checkpoint privado MS configurado.', 0.0);
        }
        try {
            return $this->checkpoint->exclusivo(function (?array $estado) {
                if (! in_array($estado['etapa'] ?? '', ['DOWNLOAD_PRONTO', 'DOWNLOAD_INICIADO', 'CONCLUIDO'], true)) {
                    return $this->falha('retry', 0, 'Não há emissão confirmada recuperável nesta intenção MS.', 0.0);
                }
                $this->pedidoDownload = $estado;
                if ($estado['etapa'] === 'CONCLUIDO') {
                    return $this->respostaPdf(base64_decode($estado['pdf'], true), 200,
                        $estado['tipo'], $estado['documento'], $estado['vigente'], $estado['gasto'], $estado['api']);
                }
                $jar = new CookieJar(false, $estado['cookies']);

                return $this->baixarComCheckpoint($this->cliente($jar), $jar, $estado['api'] ? new DiagnosticoEstadual('MS') : null);
            });
        } catch (\Throwable) {
            return $this->falha('retry', 0, 'A recuperação privada MS foi interrompida; não repetir emissão.', $this->pedidoDownload['gasto'] ?? 0.0);
        }
    }

    private function consultarNovaIntencao(string $slug, array $params): RespostaProvider
    {
        $tipo = strtoupper(trim((string) ($params['tipo'] ?? 'cnpj')));
        $documento = Documento::normalizar((string) ($params['documento'] ?? '')) ?? '';
        $mascarado = $this->mascarar($tipo, $documento);

        if ($mascarado === null) {
            return $this->falha('fatal', 400, 'A certidão da SEFAZ-MS precisa de CNPJ, CPF ou inscrição estadual.', 0.0);
        }

        $jar = new CookieJar;
        $segredoComparacao = random_bytes(32);
        $assinaturaSessao = fn () => hash_hmac('sha256', json_encode($jar->toArray()), $segredoComparacao);
        $cliente = $this->cliente($jar);
        if ($this->checkpoint !== null) {
            // Um 307/308 no POST também não pode provocar reenvio automático da emissão.
            $cliente = $cliente->withoutRedirecting()->withOptions(['verify' => true]);
        }
        $api = ($params['somente_um_ato'] ?? false) === true;
        $ocr = ImagemEstadual::selecionar('MS', $api, $this->ocr);
        if ($api && ! $ocr?->configurado()) {
            return $this->falha('retry', 0, 'O leitor de captcha da API SEFAZ-MS não está configurado.', 0.0);
        }
        $diagnostico = $api ? new DiagnosticoEstadual('MS') : null;
        $tentativas = ($api || $this->checkpoint !== null) ? 1 : max(1, (int) config('consultas.providers.sefaz_ms.tentativas_captcha', 3));
        $custo = (float) config('consultas.providers.sefaz_ms.custo_captcha', 0.015);
        $gasto = 0.0;

        try {
            $diagnostico?->registrar('FORMULARIO', 'INICIO');
            $formulario = $cliente->get($this->url('formulario_url'));
            $diagnostico?->registrar('FORMULARIO', 'RECEBIDO', $formulario->status());
            if ($api && ! $formulario->successful()) {
                $diagnostico?->registrar('FORMULARIO', 'SEM_DOCUMENTO', $formulario->status());

                return $this->falha('retry', $formulario->status(),
                    'O formulário da SEFAZ-MS não respondeu com sucesso; não iniciamos o captcha.', 0.0);
            }
        } catch (\Throwable $e) {
            if ($diagnostico === null) {
                report($e);
            }
            $diagnostico?->registrar('FORMULARIO', 'ERRO_TRANSPORTE');

            return $this->falha('retry', 0, 'O portal da SEFAZ-MS não respondeu.', $gasto);
        }

        for ($i = 1; $i <= $tentativas; $i++) {
            $sessaoAntesImagem = $assinaturaSessao();
            $imagemIniciada = microtime(true);
            $sessaoDaImagem = null;
            $texto = $this->resolverCaptcha($cliente, $ocr, $diagnostico,
                function () use (&$sessaoDaImagem, $assinaturaSessao) {
                    $sessaoDaImagem = $assinaturaSessao();
                });

            if ($texto === null) {
                $gasto += $custo;

                continue;
            }

            $gasto += $custo;
            ($this->evidenciaCaptcha)?->__invoke('ANTES_VALIDACAO', [
                'segundos_desde_inicio_imagem' => microtime(true) - $imagemIniciada,
                'cookie_jar_tem_cookies' => count($jar) > 0,
                'sessao_alterada_na_imagem' => ! hash_equals($sessaoAntesImagem, $sessaoDaImagem),
                'sessao_preservada_apos_ocr' => hash_equals($sessaoDaImagem, $assinaturaSessao()),
            ]);
            $validacao = $this->postarJson($cliente, $this->url('validar_url'), [
                'tipoIdentificacao' => $tipo,
                'numeroIdentificacao' => $mascarado,
                // O campo se chama `CaptchaNumero`, mas o que vai nele é o TEXTO lido da imagem.
                'CaptchaNumero' => mb_strtolower($texto),
            ], $diagnostico, 'VALIDACAO');

            if ($validacao === null) {
                ($this->evidenciaCaptcha)?->__invoke('VALIDACAO', ['json_recebido' => false]);

                return $this->falha('retry', 0, 'A SEFAZ-MS não respondeu à validação.', $gasto);
            }

            ($this->evidenciaCaptcha)?->__invoke('VALIDACAO', [
                'json_recebido' => true, 'status_ok' => ($validacao['status'] ?? '') === 'ok',
                'captcha_recusado' => $this->ehCaptchaErrado((string) ($validacao['mensagem'] ?? '')),
                'sessao_preservada_na_resposta' => hash_equals($sessaoDaImagem, $assinaturaSessao()),
            ]);

            if (($validacao['status'] ?? '') !== 'ok') {
                $mensagem = trim((string) ($validacao['mensagem'] ?? ''));

                if ($this->ehCaptchaErrado($mensagem)) {
                    $diagnostico?->registrar('VALIDACAO', 'CAPTCHA_RECUSADO');

                    continue;
                }

                $diagnostico?->registrar('VALIDACAO', 'SEM_DOCUMENTO');

                return $this->desfechoSemDocumento($mensagem, $tipo, $documento, $gasto);
            }

            return $this->emitir($cliente, $validacao, $tipo, $documento, $gasto, $api, $diagnostico, $jar);
        }

        return $this->falha('retry', 0, "O captcha da SEFAZ-MS não foi resolvido em {$tentativas} tentativas.", $gasto);
    }

    /**
     * Passo 3 e 4. A chave escolhida decide se REEMITE a certidão vigente ou gera uma nova — o
     * padrão é reemitir, porque a origem já disse que existe uma válida.
     */
    private function emitir(PendingRequest $cliente, array $validacao, string $tipo, string $documento, float $gasto, bool $api = false, ?DiagnosticoEstadual $diagnostico = null, ?CookieJar $jar = null): RespostaProvider
    {
        $vigente = (bool) ($validacao['possuiCertidao'] ?? false);
        $reemitir = (bool) config('consultas.providers.sefaz_ms.reemitir_vigente', true);
        $chave = (string) ((($vigente && $reemitir) ? ($validacao['chavep'] ?? '') : '') ?: ($validacao['chave'] ?? ''));

        if ($chave === '') {
            $diagnostico?->registrar('VALIDACAO', 'CHAVE_AUSENTE');

            return $this->falha('retry', 200, 'A SEFAZ-MS validou o pedido mas não devolveu a chave da certidão.', $gasto, true);
        }

        if ($this->checkpoint !== null) {
            $this->pedidoDownload = [
                'etapa' => 'EMISSAO_INICIADA', 'tipo' => $tipo, 'documento' => $documento,
                'gasto' => $gasto, 'api' => $api, 'vigente' => $vigente, 'chave' => $chave,
                'cookies' => $jar->toArray(),
            ];
            $this->checkpoint->salvar($this->pedidoDownload);
        }
        $emissao = $this->postarJson($cliente, $this->url('emissao_url'), ['chave' => $chave], $diagnostico, 'EMISSAO');

        if ($emissao === null) {
            return $this->falha('retry', 0, 'A SEFAZ-MS não respondeu ao pedido de emissão.', $gasto, true);
        }

        if (($emissao['status'] ?? '') !== 'ok') {
            $diagnostico?->registrar('EMISSAO', 'SEM_DOCUMENTO');

            return $this->desfechoSemDocumento(trim((string) ($emissao['mensagem'] ?? '')), $tipo, $documento, $gasto);
        }

        if ($this->checkpoint !== null) {
            $solicitacao = (string) ($emissao['solicitacao'] ?? '');
            if ($solicitacao === '') {
                return $this->falha('retry', 200, 'A emissão MS não devolveu a solicitação; não repetir emissão.', $gasto, true);
            }
            $this->pedidoDownload = [...$this->pedidoDownload, 'etapa' => 'DOWNLOAD_PRONTO',
                'url' => $this->url('imprimir_url').'?'.http_build_query(['chave' => $chave, 'solicitacao' => $solicitacao]),
                'cookies' => $jar->toArray(), 'retornos' => []];
            $this->checkpoint->salvar($this->pedidoDownload);

            return $this->baixarComCheckpoint($cliente, $jar, $diagnostico);
        }

        try {
            $diagnostico?->registrar('PDF', 'INICIO');
            $pdf = $cliente->get($this->url('imprimir_url'), [
                'chave' => $chave,
                'solicitacao' => (string) ($emissao['solicitacao'] ?? ''),
            ]);
            $diagnostico?->registrar('PDF', 'RECEBIDO', $pdf->status());
            // Piloto privado: distinguir redirect de captcha sem exportar Location,
            // chaves/query ou Set-Cookie. O transporte normal não é alterado.
            $localizacao = parse_url((string) $pdf->header('Location'));
            $rotasPublicas = ['/pndfis/Home/Emissao', '/pndfis/Home/Imprimir',
                '/pndfis/Home/Error', '/pndfis/Home/Erro', '/pndfis/Home/Index', '/pndfis/Error'];
            ($this->evidenciaCaptcha)?->__invoke('DOWNLOAD', [
                'http' => $pdf->status(), 'bytes' => strlen($pdf->body()),
                'redirecionamento' => $pdf->redirect(),
                'destino_mesmo_host' => ! empty($localizacao) && (! isset($localizacao['host'])
                    || $localizacao['host'] === 'servicos.efazenda.ms.gov.br'),
                'rota_publica' => in_array($localizacao['path'] ?? '', $rotasPublicas, true)
                    ? $localizacao['path'] : 'NAO_IDENTIFICADA',
                'query_omitida' => isset($localizacao['query']),
            ]);
        } catch (\Throwable $e) {
            if ($diagnostico === null) {
                report($e);
            }
            $diagnostico?->registrar('PDF', 'ERRO_TRANSPORTE');

            return $this->falha('retry', 0, 'A SEFAZ-MS emitiu a certidão, mas o download não respondeu.', $gasto, true);
        }

        $corpo = $pdf->body();

        if (! str_starts_with($corpo, '%PDF') && ! str_contains((string) $pdf->header('Content-Type'), 'application/pdf')) {
            $diagnostico?->registrar('PDF', 'SEM_DOCUMENTO', $pdf->status());

            return $this->falha('retry', $pdf->status(), 'A SEFAZ-MS emitiu a certidão, mas o arquivo não veio.', $gasto, true);
        }

        return $this->respostaPdf($corpo, $pdf->status(), $tipo, $documento, $vigente, $gasto, $api, $diagnostico);
    }

    private function respostaPdf(string $corpo, int $http, string $tipo, string $documento, bool $vigente, float $gasto, bool $api, ?DiagnosticoEstadual $diagnostico = null): RespostaProvider
    {
        if ($api) {
            $resposta = \App\Services\Consultas\Pdf\DocumentoEstadualApi::conferir('MS', $corpo, $documento,
                $this->rawPdf($corpo, $tipo, $documento, $vigente), $http, round($gasto, 4));
            $diagnostico?->registrar('CONFERENCIA_PDF', $resposta->status === 'sucesso' ? 'CONFERIDO' : 'RECUSADO');

            return $resposta;
        }

        return new RespostaProvider('sucesso', $http,
            $this->rawPdf($corpo, $tipo, $documento, $vigente),
            billable: false, price: round($gasto, 4), origemRespondeu: true);
    }

    private function baixarComCheckpoint(PendingRequest $cliente, CookieJar $jar, ?DiagnosticoEstadual $diagnostico = null): RespostaProvider
    {
        // Redirects automáticos não podem sair do contrato e perder a captura intermediária.
        $cliente = $cliente->withoutRedirecting()->withOptions(['verify' => true]);
        $p = &$this->pedidoDownload;
        $visitadas = [];
        for ($salto = 0; $salto < 4; $salto++) {
            $url = $p['url'];
            $partes = parse_url($url);
            if (($partes['scheme'] ?? '') !== 'https' || ($partes['host'] ?? '') !== 'servicos.efazenda.ms.gov.br'
                || ! in_array($partes['path'] ?? '', ['/pndfis/Home/Imprimir', '/pndfis/Home/Impressao'], true) || isset($partes['user'])
                || isset($partes['pass']) || isset($partes['port']) || isset($partes['fragment']) || isset($visitadas[$url])) {
                return $this->falha('retry', 0, 'O destino do download MS exige diagnóstico; não repetir emissão.', $p['gasto'], true);
            }
            $visitadas[$url] = true;
            $p['etapa'] = 'DOWNLOAD_INICIADO';
            $p['cookies'] = $jar->toArray();
            $this->checkpoint->salvar($p);
            try {
                $diagnostico?->registrar('PDF', 'INICIO');
                $resposta = $cliente->get($url);
                $diagnostico?->registrar('PDF', 'RECEBIDO', $resposta->status());
            } catch (\Throwable) {
                $diagnostico?->registrar('PDF', 'ERRO_TRANSPORTE');

                return $this->falha('retry', 0, 'Download MS interrompido; contexto preservado para recuperação exclusiva.', $p['gasto'], true);
            }
            $location = (string) $resposta->header('Location');
            $p['cookies'] = $jar->toArray();
            $p['retornos'][] = ['http' => $resposta->status(), 'location' => $location];
            $p['etapa'] = 'DOWNLOAD_PRONTO';
            if ($resposta->redirect() && $location !== '') {
                // Resolver URI não autoriza segui-la: a próxima iteração valida origem/rota/TLS.
                $p['url'] = (string) \GuzzleHttp\Psr7\UriResolver::resolve(new \GuzzleHttp\Psr7\Uri($url), new \GuzzleHttp\Psr7\Uri($location));
            }
            if ($resposta->successful() && str_starts_with($resposta->body(), '%PDF-') && strlen($resposta->body()) <= 5 * 1024 * 1024) {
                $p['etapa'] = 'CONCLUIDO';
                $p['pdf'] = base64_encode($resposta->body());
            }
            $this->checkpoint->salvar($p);
            if ($p['etapa'] === 'CONCLUIDO') {
                return $this->respostaPdf($resposta->body(), $resposta->status(), $p['tipo'], $p['documento'], $p['vigente'], $p['gasto'], $p['api'], $diagnostico);
            }
            if (! $resposta->redirect()) {
                return $this->falha('retry', $resposta->status(), 'A intenção MS ainda não entregou PDF; não repetir emissão.', $p['gasto'], true);
            }
        }

        return $this->falha('retry', 0, 'Limite de redirects MS atingido; contexto preservado sem nova emissão.', $p['gasto'], true);
    }

    /**
     * A origem respondeu e não entregou documento. Só o restritivo MEDIDO vira resposta sobre o
     * alvo; o resto é `retry` — afirmar débito a partir de uma mensagem que ninguém mediu é o erro
     * que o `certidao_tcu` cometeu em 2026-07-29.
     */
    private function desfechoSemDocumento(string $mensagem, string $tipo, string $documento, float $gasto): RespostaProvider
    {
        $restrita = (string) config('consultas.providers.sefaz_ms.restrita_regex', '');

        if ($mensagem !== '' && $restrita !== '' && preg_match($restrita, $mensagem) === 1) {
            return new RespostaProvider('sucesso', 200, [
                'tipo_consulta' => $tipo,
                'documento' => $documento,
                'restrita_contribuinte' => true,
                'mensagem_origem' => $mensagem,
            ], billable: false, price: round($gasto, 4), origemRespondeu: true);
        }

        return $this->falha('retry', 200, $mensagem !== '' ? $mensagem : 'A SEFAZ-MS recusou o pedido sem dizer por quê.', $gasto, true);
    }

    /** O PDF É a certidão; `melhorEsforco` porque PDF de portal nem sempre abre no leitor nativo. */
    private function rawPdf(string $pdf, string $tipo, string $documento, bool $vigente): array
    {
        return array_filter([
            'tipo_consulta' => $tipo,
            'documento' => $documento,
            // A origem disse que já existia certidão válida e nós reaproveitamos em vez de gerar outra.
            'reemissao_vigente' => $vigente ?: null,
            ...$this->camposDoTexto(TextoPdf::melhorEsforco($pdf, true)),
            'certidao_pdf_base64' => base64_encode($pdf),
            'certidao_pdf_sha256' => hash('sha256', $pdf),
        ], fn ($v) => $v !== null && $v !== '');
    }

    /**
     * Os campos lidos do TEXTO do documento — separado do PDF para ser testável sem poppler.
     *
     * Medido contra a certidão real 210059/2026 (nosso CNPJ) no ato de 30/10/2026: os três rótulos
     * que a família usa (`Emitida em`, `Data de emissão`, `válida por N dias`) NÃO existem em MS, e
     * por isso o primeiro ato voltou com `situacao` e mais nada.
     */
    private function camposDoTexto(string $bruto): array
    {
        $texto = preg_replace('/\s+/u', ' ', $bruto) ?? '';
        $emissao = $this->casar('/Emitida?\s+em:?\s*(\d{2}\/\d{2}\/\d{4})/iu', $texto)
            ?: $this->casar('/Data\s+(?:da\s+)?emiss.o:?\s*(\d{2}\/\d{2}\/\d{4})/iu', $texto)
            // MS: "Certidão emitida às 18:17:00 horas do dia 07/10/2026 (hora e data - MS)."
            ?: $this->casar('/emitida\s+(?:[àa]s\s+[\d:]+\s+horas\s+)?do\s+dia\s+(\d{2}\/\d{2}\/\d{4})/iu', $texto);

        return [
            'situacao' => $this->casar('/CERTID.O\s+(NEGATIVA|POSITIVA(?:\s+COM\s+EFEITO\s+DE\s+NEGATIVA)?)/iu', $texto),
            'certidao_codigo' => $this->numeroDaCertidao($texto),
            'data_emissao' => $emissao,
            'data_validade' => $this->casar('/v.lida\s+at.\s*:?\s*(\d{2}\/\d{2}\/\d{4})/iu', $texto)
                ?: $this->validade($emissao, $this->prazoEmDias($texto)),
        ];
    }

    /**
     * Quantos dias a própria certidão declara valer.
     *
     * 🔴 MS escreve o prazo POR EXTENSO — "Certidão válida até sessenta dias a contar da data de
     * sua expedição", medido em 30/10/2026. A regex de dígitos da família não casava nada e a
     * certidão real saiu sem validade nenhuma. Dígito continua sendo tentado primeiro, para quando
     * a origem mudar de forma; palavra fora da lista devolve 0 e a validade fica VAZIA, nunca
     * chutada — data de validade errada em certidão é pior que data ausente.
     */
    private function prazoEmDias(string $texto): int
    {
        if (($digitos = $this->casar('/v.lida\s+(?:at.|por)\s+(\d{1,3})\s+dias/iu', $texto)) !== '') {
            return (int) $digitos;
        }

        $extenso = $this->casar('/v.lida\s+(?:at.|por)\s+([\p{L}\s]{4,20}?)\s+dias/iu', $texto);

        return match (preg_replace('/\s+/u', ' ', mb_strtolower($extenso))) {
            'quinze' => 15,
            'trinta' => 30,
            'sessenta' => 60,
            'noventa' => 90,
            'cento e vinte' => 120,
            default => 0,
        };
    }

    /**
     * O número da certidão, só com rótulo EXPLÍCITO.
     *
     * 🔴 Já teve versão frouxa (`(?:Número|Código|Certidão)…`) que leu `EGATIVA` do título
     * "CERTIDÃO NEGATIVA DE DÉBITOS" e serviu isso como número do documento. Em campo não medido, a
     * regra é exigir o rótulo com separador: não achar é melhor que achar errado.
     *
     * Medido em 30/10/2026: MS põe o número no PRÓPRIO título — "CERTIDÃO NEGATIVA DE DÉBITOS
     * NÚM:210059/2026" — com rótulo curto e grudado nos dois pontos. Os três rótulos da família que
     * vinham depois seguem como fallback e continuam sendo hipótese.
     */
    private function numeroDaCertidao(string $texto): string
    {
        foreach ([
            '/N[ÚU]M\.?\s*[:\-]\s*(\d+\/\d{4})/iu',
            '/N[úu]mero\s+de\s+controle\s*[:\-]\s*([\w.\/-]{6,})/iu',
            '/C[óo]digo\s+de\s+controle\s*[:\-]\s*([\w.\/-]{6,})/iu',
            '/Certid[ãa]o\s+n[º°o]\.?\s*[:\-]?\s*(\d[\w.\/-]{5,})/iu',
        ] as $regex) {
            if (($achado = $this->casar($regex, $texto)) !== '') {
                return $achado;
            }
        }

        return '';
    }

    private function resolverCaptcha(PendingRequest $cliente, TwoCaptcha|CapSolver $ocr, ?DiagnosticoEstadual $diagnostico = null, ?\Closure $imagemRecebida = null): ?string
    {
        try {
            $imagem = $cliente->get($this->url('captcha_url'), ['t' => (string) now()->getTimestampMs()]);
            $diagnostico?->registrar('IMAGEM_CAPTCHA', 'RECEBIDO', $imagem->status());
        } catch (\Throwable $e) {
            if ($diagnostico === null) {
                report($e);
            }
            $diagnostico?->registrar('IMAGEM_CAPTCHA', 'ERRO_TRANSPORTE');

            return null;
        }

        if (! str_contains((string) $imagem->header('Content-Type'), 'image')) {
            $diagnostico?->registrar('IMAGEM_CAPTCHA', 'FORMATO_NAO_IMAGEM', $imagem->status());

            return null;
        }

        // Minúsculas: o campo da tela tem `text-transform: lowercase`, então maiúscula não ajuda.
        $imagemRecebida?->__invoke();
        ($this->evidenciaCaptcha)?->__invoke('IMAGEM', ['bytes' => $imagem->body()]);
        $diagnostico?->registrar('OCR', 'INICIO');
        $texto = $ocr->resolverImagem(base64_encode($imagem->body()), ['case' => false]);
        ($this->evidenciaCaptcha)?->__invoke('OCR', ['texto' => $texto, 'texto_submetido' => $texto === null ? null : mb_strtolower($texto)]);
        $diagnostico?->registrar('OCR', $texto === null ? 'SEM_SOLUCAO' : 'RESOLVIDO');

        return $texto;
    }

    private function ehCaptchaErrado(string $mensagem): bool
    {
        return $mensagem !== '' && preg_match('/captcha|imagem|c.digo\s+de\s+seguran.a/iu', $mensagem) === 1;
    }

    /** @return array<string, mixed>|null */
    private function postarJson(PendingRequest $cliente, string $url, array $campos, ?DiagnosticoEstadual $diagnostico = null, string $etapa = 'VALIDACAO'): ?array
    {
        try {
            $diagnostico?->registrar($etapa, 'INICIO');
            $resposta = $cliente->asForm()->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->post($url, $campos);
        } catch (\Throwable $e) {
            if ($diagnostico === null) {
                report($e);
            }
            $diagnostico?->registrar($etapa, 'ERRO_TRANSPORTE');

            return null;
        }

        $json = $resposta->json();
        $diagnostico?->registrar($etapa, is_array($json) ? 'JSON_RECEBIDO' : 'RESPOSTA_NAO_JSON', $resposta->status());

        return is_array($json) ? $json : null;
    }

    /** O documento com a máscara que o `jquery.maskedinput` monta na tela. */
    private function mascarar(string $tipo, string $documento): ?string
    {
        return match (true) {
            $tipo === 'CNPJ' && strlen($documento) === 14 => vsprintf('%s.%s.%s/%s-%s', [
                substr($documento, 0, 2), substr($documento, 2, 3), substr($documento, 5, 3),
                substr($documento, 8, 4), substr($documento, 12),
            ]),
            $tipo === 'CPF' && strlen($documento) === 11 => vsprintf('%s.%s.%s-%s', [
                substr($documento, 0, 3), substr($documento, 3, 3), substr($documento, 6, 3), substr($documento, 9),
            ]),
            $tipo === 'IE' && strlen($documento) === 9 => vsprintf('%s.%s.%s-%s', [
                substr($documento, 0, 2), substr($documento, 2, 3), substr($documento, 5, 3), substr($documento, 8),
            ]),
            default => null,
        };
    }

    private function validade(string $emissao, int $dias): string
    {
        if ($emissao === '' || $dias <= 0) {
            return '';
        }

        try {
            return Carbon::createFromFormat('d/m/Y', $emissao)->addDays($dias)->format('d/m/Y');
        } catch (\Throwable) {
            return '';
        }
    }

    private function casar(string $regex, string $texto): string
    {
        return preg_match($regex, $texto, $m) ? trim($m[1]) : '';
    }

    private function cliente(CookieJar $jar): PendingRequest
    {
        return Http::timeout((int) config('consultas.providers.sefaz_ms.timeout', 60))
            ->withHeaders([
                'User-Agent' => (string) config('consultas.providers.sefaz_ms.user_agent',
                    'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36'),
                'Referer' => $this->url('formulario_url'),
            ])
            ->withOptions(['cookies' => $jar]);
    }

    private function url(string $chave): string
    {
        $base = rtrim((string) config('consultas.providers.sefaz_ms.base_url', 'https://servicos.efazenda.ms.gov.br/pndfis'), '/');

        return $base.match ($chave) {
            'formulario_url' => '/Home/Emissao',
            'captcha_url' => '/Captcha/Show',
            'validar_url' => '/Home/Validar',
            'emissao_url' => '/Home/Emissao',
            'imprimir_url' => '/Home/Imprimir',
            default => throw new \LogicException("Rota desconhecida da SEFAZ-MS: {$chave}"),
        };
    }

    private function falha(string $status, int $http, string $mensagem, float $gasto, ?bool $origemRespondeu = null): RespostaProvider
    {
        return new RespostaProvider($status, $http, [], $mensagem, billable: false, price: round($gasto, 4), origemRespondeu: $origemRespondeu);
    }
}
