<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Providers\Concerns\ColetaPaginasDaOrigem;
use App\Services\Consultas\WebCidadao\CertidaoPdfParser;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;

/**
 * Betha Cidadão Web (`e-gov.betha.com.br/cdweb`): certidão negativa de débitos do IMÓVEL pela
 * inscrição imobiliária, num servidor ÚNICO do fornecedor para todas as prefeituras clientes.
 *
 * Origem pública e gratuita, JSF + RichFaces (A4J), sem login. A prefeitura é uma ENTIDADE do
 * portal (código numérico, ex.: Barbacena = 668), escolhida na tela inicial por UF. Medido em
 * 30/11/2026 com três emissões reais em Barbacena (duas negativas, uma positiva). Contrato:
 * `docs/provedores/prefeituras/betha-cidadao-web.md`. Passos, numa sessão (cookie `JSESSIONID`):
 *
 *  1. GET `{base}/` → redireciona à versão vigente (`/cdweb/03114-578/main.faces`). O caminho da
 *     versão é lido do `action` do form, nunca fixado.
 *  2. POST A4J do seletor de UF (valor lido do rótulo "MG - Minas Gerais") → lista de entidades.
 *  3. POST do form com `municipios={entidade}` + `selecionar-button` → área do contribuinte, cujo
 *     `contextPath` (`/cdweb/03114-578/contribuinte`) vem da página.
 *  4. GET `rel_cndimovel.faces`: confere `entidadeName` (a prefeitura aberta) e lê o form.
 *  5. POST A4J da busca pela inscrição (`inscrImob` + `btInscrImob`). Erro vem em
 *     `sm1.add(..., message:"...")`; achado vem numa tabela com o código interno do imóvel.
 *  6. POST `report` com o `getData()` do `bfc.js` → `<report reportId>`; o mesmo pedido com o
 *     `reportId`, e depois só `repType` + `reportId`, até `<url>` (PDF) ou `<message>` (recusa).
 *     O servidor fecha a conexão numa das voltas (medido): a volta fechada só conta como espera.
 *  7. GET do PDF (`reportasync.faces/anonymous_cnd-imovel-padrao_*.pdf`).
 *
 * ⚠️ 3 das 69 entidades com a certidão pedem captcha de imagem (Ribeirão das Neves, Timóteo,
 * Rincão): token em `textCaptcha`, imagem em `bfcfaces/captcha.jpg?text={token}`, token novo em
 * `?gen=true`. O caminho está aqui, mas nenhuma dessas cidades teve emissão real ainda.
 */
class BethaCidadaoWebProvider implements ConsultaProvider
{
    use ColetaPaginasDaOrigem;

    /** Campos que o `Report.getData()` do portal nunca manda. */
    private const FORA_DO_RELATORIO = [
        'BETHA_SERIALIZABLE_DATA', 'javax.faces.ViewState', 'com.sun.faces.VIEW', 'mainForm:repParamsEncode',
        'prevent_autofill', 'jsf_tree', 'jsf_viewid',
    ];

    public function __construct(
        private TwoCaptcha $captcha = new TwoCaptcha,
        private CertidaoPdfParser $pdf = new CertidaoPdfParser,
    ) {}

    public function nome(): string
    {
        return 'betha_cidadao_web';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $this->zerarPaginas();

        $inscricao = trim(preg_replace('/\s+/', ' ', (string) ($params['inscricao'] ?? '')) ?? '');
        $entidade = trim((string) ($params['entidade'] ?? ''));
        $uf = strtoupper(trim((string) ($params['uf'] ?? '')));
        $municipio = trim((string) ($params['municipio'] ?? ''));
        $base = rtrim((string) (($params['base_url'] ?? '') ?: config('consultas.providers.betha_cidadao_web.url')), '/');
        $contexto = ['inscricao' => $inscricao, 'municipio' => $municipio, 'uf' => $uf];

        if ($inscricao === '' || $entidade === '' || $uf === '' || $base === '') {
            return $this->falha('fatal', 400, 'Consulta sem a inscrição do imóvel ou sem a prefeitura atendida.');
        }

        $host = $this->host($base);
        $timeout = (int) config('consultas.providers.betha_cidadao_web.timeout', 45);
        $cookies = new CookieJar;
        $cidade = $municipio !== '' ? $municipio : 'do município';

        // 1) Tela inicial: a versão vigente do portal e o seletor de UF.
        $inicio = $this->pedir('GET', $base.'/', [], $cookies, $timeout);

        if ($inicio === null || $inicio->status() >= 400) {
            return $this->falha('retry', $inicio?->status() ?? 0, 'O portal Betha da prefeitura não abriu.');
        }

        $principal = $this->formulario($this->utf8($inicio->body()));
        $estado = $principal === null ? null : $this->opcao($principal['html'], 'mainForm:estados', fn (string $rotulo) => str_starts_with($rotulo, $uf.' -'));
        $a4jEstado = $principal === null ? null : $this->a4j($principal['html'], 'mainForm:estados');

        if ($principal === null || $a4jEstado === null) {
            return $this->falha('retry', $inicio->status(), 'A tela inicial do portal Betha mudou de formato e não foi reconhecida.');
        }

        if ($estado === null) {
            return $this->falha('fatal', $inicio->status(), "O portal Betha não atende prefeituras de {$uf}.");
        }

        $acao = $host.$this->semSessao($principal['action']);

        // 2) Entidades da UF.
        $lista = $this->pedir('POST', $acao, array_merge($principal['campos'], [
            'mainForm:estados' => $estado,
            'mainForm:municipios' => '',
            $a4jEstado['grupo'] => $a4jEstado['grupo'],
            'AJAXREQUEST' => $a4jEstado['container'],
        ]), $cookies, $timeout, $base.'/');

        if ($lista === null || $lista->status() >= 400) {
            return $this->falha('retry', $lista?->status() ?? 0, 'O portal Betha não devolveu a lista de prefeituras da UF.');
        }

        $listaHtml = $this->utf8($lista->body());

        if ($this->opcao($listaHtml, 'mainForm:municipios', fn (string $rotulo, string $valor) => $valor === $entidade) === null) {
            $this->coletarPagina('Prefeituras da UF no portal Betha', 'POST', $acao, ['estado' => $uf], $lista);

            return $this->falha('fatal', $lista->status(), "A Prefeitura de {$cidade} não está mais no portal Betha Cidadão Web.", origemRespondeu: true);
        }

        // 3) Entra na entidade.
        $entrada = $this->pedir('POST', $acao, array_merge($principal['campos'], array_filter([
            'mainForm:estados' => $estado,
            'mainForm:municipios' => $entidade,
            'mainForm:selecionar-button' => '',
            'javax.faces.ViewState' => $this->viewState($listaHtml),
        ], fn ($valor) => $valor !== null)), $cookies, $timeout, $base.'/');

        $contextPath = $entrada === null ? null : $this->contextPath($entrada->body());

        if ($contextPath === null) {
            return $this->falha('retry', $entrada?->status() ?? 0, "O portal Betha não abriu a área da Prefeitura de {$cidade}.");
        }

        $area = $host.$contextPath;

        // 4) A tela da certidão do imóvel.
        $telaUrl = $area.'/rel_cndimovel.faces';
        $tela = $this->pedir('GET', $telaUrl, [], $cookies, $timeout);

        if ($tela === null || $tela->status() >= 400) {
            return $this->falha('retry', $tela?->status() ?? 0, 'O portal Betha não abriu a tela da certidão do imóvel.');
        }

        $telaHtml = $this->utf8($tela->body());
        $this->coletarPagina('Formulário da certidão do imóvel', 'GET', $telaUrl, ['entidade' => $entidade], $tela, principal: false);

        // 🔴 Certidão emitida na prefeitura errada é papel de outra cidade: confere a entidade aberta.
        if (! preg_match('/entidadeName\s*=\s*"'.preg_quote($entidade, '/').'"/', $telaHtml)) {
            return $this->falha('retry', $tela->status(), "O portal Betha abriu outra prefeitura no lugar de {$cidade}.");
        }

        $form = $this->formulario($telaHtml);

        if ($form === null) {
            return $this->falha('retry', $tela->status(), 'A tela da certidão do imóvel mudou de formato e não foi reconhecida.');
        }

        // 21 das 69 prefeituras do mapa não têm o campo da inscrição: a tela pede o CÓDIGO do imóvel
        // (Conselheiro Lafaiete, Mariana, Jardinópolis, Serrana…, medido em 30/11/2026).
        $porCodigo = ! array_key_exists('mainForm:inscrImob', $form['campos']) && array_key_exists('mainForm:iImoveis', $form['campos']);

        if (! $porCodigo && ! array_key_exists('mainForm:inscrImob', $form['campos'])) {
            return $this->falha(
                'fatal',
                $tela->status(),
                "A Prefeitura de {$cidade} só emite a certidão do imóvel pelo CPF ou CNPJ do proprietário, e não pela inscrição imobiliária.",
                origemRespondeu: true,
            );
        }

        // O campo é um inteiro do portal ("deve ser um número entre -2147483648 e 2147483647").
        if ($porCodigo && (preg_match('/^\d{1,10}$/', $inscricao) !== 1 || (int) $inscricao < 1 || (int) $inscricao > 2147483647)) {
            return $this->falha(
                'fatal',
                $tela->status(),
                "A Prefeitura de {$cidade} pede o código do imóvel (o número do cadastro no carnê do IPTU), e não a inscrição imobiliária.",
                origemRespondeu: true,
            );
        }

        $campoBusca = $porCodigo ? 'mainForm:iImoveis' : 'mainForm:inscrImob';
        $botaoBusca = $porCodigo ? 'mainForm:btIImoveis' : 'mainForm:btInscrImob';
        $a4jBusca = $this->a4j($telaHtml, $botaoBusca);

        if ($a4jBusca === null) {
            return $this->falha('retry', $tela->status(), 'A tela da certidão do imóvel mudou de formato e não foi reconhecida.');
        }

        // 5) Busca pela inscrição: como foi digitada, na máscara da tela e com o último grupo sem
        //    zeros à esquerda. Cada busca é de graça; só o captcha (quando há) custa.
        $comCaptcha = array_key_exists('mainForm:validationCaptcha', $form['campos']);
        $token = $comCaptcha ? ($form['campos']['textCaptcha'] ?? '') : '';
        $tentativas = max(1, (int) config('consultas.providers.betha_cidadao_web.tentativas_captcha', 3));
        $recusas = 0;
        $achado = null;
        $mensagemOrigem = null;
        $busca = null;
        $acaoBusca = $host.$this->semSessao($form['action']);

        foreach ($porCodigo ? [$inscricao] : $this->candidatos($inscricao, $this->mascara($form['campos'])) as $candidato) {
            while (true) {
                $resposta = null;

                if ($comCaptcha) {
                    $resposta = $this->resolverCaptcha($area, $token, $cookies, $timeout, $telaUrl);

                    if ($resposta === null) {
                        return $this->falha('retry', 0, 'Não foi possível ler o captcha do portal Betha da prefeitura.');
                    }
                }

                $corpo = array_merge($form['campos'], array_filter([
                    $campoBusca => $candidato,
                    $botaoBusca => $botaoBusca,
                    'AJAXREQUEST' => $a4jBusca['container'],
                    'textCaptcha' => $comCaptcha ? $token : null,
                    'mainForm:validationCaptcha' => $resposta,
                ], fn ($valor) => $valor !== null));
                unset($corpo['prevent_autofill']);

                $busca = $this->pedir('POST', $acaoBusca, $corpo, $cookies, $timeout, $telaUrl);

                if ($busca === null || $busca->status() >= 400) {
                    return $this->falha('retry', $busca?->status() ?? 0, 'O portal Betha não respondeu à busca do imóvel.');
                }

                $buscaHtml = $this->utf8($busca->body());
                $mensagens = $this->mensagens($buscaHtml);
                $linhas = $this->imoveis($buscaHtml);

                if ($linhas !== []) {
                    foreach ($linhas as $linha) {
                        if ($porCodigo ? ltrim($linha['codigo'], '0') === ltrim($candidato, '0') : $this->mesmaInscricao($linha['inscricao'], $candidato)) {
                            $achado = $linha + ['html' => $buscaHtml];
                            break 3;
                        }
                    }

                    return $this->falha('retry', $busca->status(), 'O portal Betha devolveu um imóvel com outra inscrição.');
                }

                $mensagem = $mensagens[0] ?? '';

                if ($comCaptcha && preg_match('/c[óo]digo de valida[çc][ãa]o|captcha/iu', $mensagem) === 1) {
                    if (++$recusas >= $tentativas) {
                        return $this->falha('retry', $busca->status(), 'O captcha do portal Betha não foi aceito em '.$tentativas.' tentativas.');
                    }

                    $novo = $this->pedir('GET', $area.'/bfcfaces/captcha.jpg?gen=true', [], $cookies, $timeout, $telaUrl);
                    $token = trim((string) $novo?->body());

                    if ($token === '') {
                        return $this->falha('retry', $novo?->status() ?? 0, 'O portal Betha não entregou um captcha novo.');
                    }

                    continue;
                }

                if (preg_match('/n[ãa]o foi encontrad/iu', $mensagem) === 1) {
                    $mensagemOrigem = $mensagem;
                    break;
                }

                $this->coletarPagina('Resposta da busca do imóvel', 'POST', $acaoBusca, ['inscricao' => $candidato], $busca);

                return $mensagem !== ''
                    ? $this->falha('fatal', $busca->status(), $mensagem, $contexto, origemRespondeu: true)
                    : $this->falha('retry', $busca->status(), 'A resposta da busca do imóvel no portal Betha não foi reconhecida.');
            }
        }

        if ($achado === null) {
            $this->coletarPagina('Resposta da busca do imóvel', 'POST', $acaoBusca, ['inscricao' => $inscricao], $busca);
            $mensagem = $mensagemOrigem ?? 'Imóvel não encontrado no portal Betha da prefeitura.';

            return new RespostaProvider(
                'nao_encontrado',
                $busca?->status() ?? 200,
                $contexto + ['mensagem' => $mensagem],
                $mensagem,
                billable: false,
                price: 0.0,
                paginas: $this->paginasColetadas(),
                origemRespondeu: true,
            );
        }

        $contexto['inscricao'] = $achado['inscricao'];

        // 6) Relatório assíncrono.
        $pedido = $this->parametrosRelatorio($form['html'], $achado['html'], $achado['codigo']);
        $relatorioUrl = $area.'/report';
        $documentoUrl = null;
        $recusa = null;
        $fila = $this->pedir('POST', $relatorioUrl, $pedido, $cookies, $timeout, $area.'/processrep.faces');
        $xml = (string) $fila?->body();
        $reportId = preg_match('/reportId="([^"]+)"/', $xml, $m) === 1 ? html_entity_decode($m[1]) : null;
        $voltas = max(1, (int) config('consultas.providers.betha_cidadao_web.tentativas_relatorio', 10));
        $espera = max(0, (int) config('consultas.providers.betha_cidadao_web.espera_relatorio', 3));

        for ($volta = 0; ; $volta++) {
            if (preg_match('/<url\b[^>]*>([^<]+)<\/url>/', $xml, $u) === 1) {
                $documentoUrl = html_entity_decode(trim($u[1]));
                break;
            }

            if (preg_match('/<message\b[^>]*>([^<]+)<\/message>/', $xml, $mm) === 1) {
                $recusa = trim(html_entity_decode($this->utf8($mm[1])));
                break;
            }

            if ($reportId === null || $volta >= $voltas) {
                break;
            }

            if ($volta > 0) {
                Sleep::for($espera)->seconds();
            }

            $corpo = $volta === 0
                ? $pedido + ['reportId' => $reportId]
                : ['repType' => (string) ($pedido['repType'] ?? ''), 'reportId' => $reportId];

            // Volta com a conexão fechada pelo servidor (medido em 30/11) conta só como espera.
            $xml = (string) $this->pedir('POST', $relatorioUrl, $corpo, $cookies, $timeout, $area.'/processrep.faces')?->body();
        }

        if ($recusa !== null) {
            return $this->falha('fatal', $fila?->status() ?? 200, $recusa, $contexto, origemRespondeu: true);
        }

        if ($documentoUrl === null) {
            return $this->falha('retry', $fila?->status() ?? 0, 'A prefeitura aceitou o pedido, mas o portal Betha não liberou o documento da certidão.');
        }

        // 7) O PDF.
        $documento = $this->pedir('GET', $this->absoluta($documentoUrl, $host, $area), [], $cookies, $timeout, $area.'/processrep.faces');
        $bytes = $documento?->body() ?? '';

        // `%PDF` separa documento de página de erro com HTTP 200.
        if (! str_starts_with($bytes, '%PDF')) {
            $this->coletarPagina('Documento da certidão (não veio PDF)', 'GET', $documentoUrl, [], $documento);

            return $this->falha('retry', $documento?->status() ?? 0, 'A certidão do imóvel foi gerada, mas o arquivo não veio do portal Betha.');
        }

        $texto = $this->pdf->texto($bytes);

        // 🔴 Certidão de outra inscrição nunca é entregue: o comprador levaria a do vizinho.
        if (! $this->textoTemInscricao($texto, $achado['inscricao'], $achado['codigo'])) {
            Log::warning('betha_cidadao_web: certidão sem a inscrição pedida', ['inscricao' => $achado['inscricao'], 'entidade' => $entidade]);

            return $this->falha('retry', 200, 'A certidão devolvida pela prefeitura não traz a inscrição pedida.');
        }

        return new RespostaProvider(
            'sucesso',
            200,
            $contexto + [
                'emitida' => true,
                'status' => $this->statusDoTexto($texto),
                'codigo_imovel' => $achado['codigo'],
                // Cada prefeitura tem o seu modelo do `cnd-imovel-padrao` (medido em 30/11/2026):
                // o padrão põe o número depois de "Data: … min"; Varginha, depois de "VÁLIDO ATÉ";
                // Atibaia, depois do nome da prefeitura (e não imprime validade).
                'numero_certidao' => $this->capturar($texto, '/Data:\s*\d{2}\/\d{2}\/\d{4}\s+\d{1,2}h\d{2}min\s+(\d{1,12})\b/u')
                    ?? $this->capturar($texto, '/N[ÚU]MERO\s+V[ÁA]LID[OA]\s+AT[ÉE]\s*:?\s*\d{2}\/\d{2}\/\d{4}\s+(\d{1,12})\b/iu')
                    // Socorro: "Número Validade 30/12/2026 3568", cabeçalhos juntos e os valores depois.
                    ?? $this->capturar($texto, '/N[úu]mero\s+Validade\s+\d{2}\/\d{2}\/\d{4}\s+(\d{1,12})\b/iu')
                    ?? $this->capturar($texto, '/N[úu]mero(?!\s+de\s+controle)\b[^\d]{0,80}?(\d{3,12})(?![\d\/])/iu'),
                'emissao_data' => $this->capturar($texto, '/Data:\s*(\d{2}\/\d{2}\/\d{4})/u') ?? $this->dataPorExtenso($texto),
                'data_validade' => $this->capturar($texto, '/Validade\s*:?\s*(\d{2}\/\d{2}\/\d{4})/u')
                    ?? $this->capturar($texto, '/V[ÁA]LID[OA]\s+AT[ÉE]\s*:?\s*(\d{2}\/\d{2}\/\d{4})/iu'),
                'codigo_autenticidade' => $this->capturar($texto, '/C[óo]digo de Controle\s*:?\s*(?:P[áa]gina \d+ de \d+\s+)?([A-Z0-9]{8,40})\b/u')
                    ?? $this->capturar($texto, '/N[úu]mero de controle\s*:?\s*([A-Z0-9]{8,40})\b/iu'),
                'mensagem' => null,
                // Sobe base64 e é ARQUIVADO pelo job, que apaga a chave em seguida.
                'certidao_pdf_base64' => base64_encode($bytes),
                'certidao_pdf_sha256' => hash('sha256', $bytes),
                'certidao_texto' => $texto,
            ],
            billable: false,
            price: 0.0,
            paginas: $this->paginasColetadas(),
            origemRespondeu: true,
        );
    }

    /**
     * Inscrições a tentar, na ordem: como veio; na máscara da tela (quando veio só com dígitos);
     * e com o último grupo sem zeros à esquerda. Barbacena guarda "0006.1" onde a máscara e os
     * editais escrevem "0006.001"; Varginha só acha "31.199.0370.000", nunca "311990370000"
     * (medido em 30/11/2026).
     *
     * @return list<string>
     */
    public function candidatos(string $inscricao, ?string $mascara): array
    {
        $lista = [$inscricao];
        $digitos = preg_replace('/\D/', '', $inscricao) ?? '';

        // Só dígitos: preenche os grupos da máscara na ordem; o último leva o que sobrar (1 casa ou
        // mais), porque o cadastro guarda o último grupo sem zeros (Barbacena e Atibaia, medido).
        // Grupo faltando inteiro não se completa: seria adivinhar dígito de outro imóvel.
        $grupos = $mascara === null ? [] : array_map('strlen', preg_split('/[^X]+/', $mascara, -1, PREG_SPLIT_NO_EMPTY) ?: []);
        $separadores = $mascara === null ? [] : (preg_split('/X+/', $mascara, -1, PREG_SPLIT_NO_EMPTY) ?: []);
        $antes = array_sum(array_slice($grupos, 0, -1));

        if ($grupos !== [] && count($separadores) === count($grupos) - 1 && preg_match('/^\d+$/', $inscricao) === 1
            && strlen($digitos) > $antes && strlen($digitos) <= $antes + end($grupos)) {
            $formatada = '';
            $posicao = 0;

            foreach (array_slice($grupos, 0, -1) as $i => $tamanho) {
                $formatada .= substr($digitos, $posicao, $tamanho).$separadores[$i];
                $posicao += $tamanho;
            }

            $lista[] = $formatada.substr($digitos, $posicao);
        }

        foreach ($lista as $valor) {
            if (preg_match('/^(.*\D)(0+)(\d+)$/', $valor, $m) === 1) {
                $lista[] = $m[1].$m[3];
            }
        }

        return array_values(array_unique($lista));
    }

    /** Exemplo de máscara que a tela mostra ("conforme o exemplo: XX.XX.XXX.XXXX.XXXX.XXX"). */
    private function mascara(array $campos): ?string
    {
        $texto = (string) ($campos['mainForm:mensagemPadrao'] ?? '');

        return preg_match('/exemplo:\s*([X.\-\/]+X)/u', $texto, $m) === 1 ? $m[1] : null;
    }

    /** Mesma inscrição grupo a grupo, sem diferença de zeros à esquerda. */
    private function mesmaInscricao(string $a, string $b): bool
    {
        $grupos = static fn (string $v): array => array_map(
            static fn (string $g): string => ltrim($g, '0') === '' ? '0' : ltrim($g, '0'),
            preg_split('/\D+/', trim($v), -1, PREG_SPLIT_NO_EMPTY) ?: [],
        );

        return $grupos($a) !== [] && $grupos($a) === $grupos($b);
    }

    private function resolverCaptcha(string $area, string $token, CookieJar $cookies, int $timeout, string $referer): ?string
    {
        if ($token === '') {
            return null;
        }

        $imagem = $this->pedir('GET', $area.'/bfcfaces/captcha.jpg?text='.$token, [], $cookies, $timeout, $referer);

        if ($imagem === null || $imagem->status() >= 400 || $imagem->body() === '') {
            return null;
        }

        $texto = $this->captcha->resolverImagem(base64_encode($imagem->body()));

        return $texto === null || trim($texto) === '' ? null : trim($texto);
    }

    /**
     * O `Report.getData(true)` do `bfc.js`: todos os campos do form (o original atualizado pelo
     * que a busca devolveu), sem o prefixo `mainForm:`, sem botão, sem oculto sem `id`, sem os
     * campos de estado do JSF; `iReferList` = código do imóvel escolhido.
     *
     * @return array<string, string>
     */
    private function parametrosRelatorio(string $formHtml, string $buscaHtml, string $codigo): array
    {
        $campos = $this->inputs($formHtml);

        foreach ($this->inputs($buscaHtml) as $nome => $campo) {
            $campos[$nome] = $campo;
        }

        $campos['iReferList'] = ['valor' => $codigo, 'tipo' => 'hidden', 'id' => 'iReferList'];
        $pedido = [];

        foreach ($campos as $nome => $campo) {
            if (in_array($campo['tipo'], ['button', 'submit', 'image', 'password', 'radio', 'checkbox'], true)
                || ($campo['tipo'] === 'hidden' && $campo['id'] === '')
                || in_array($nome, self::FORA_DO_RELATORIO, true)) {
                continue;
            }

            $curto = str_contains($nome, ':') ? substr($nome, strpos($nome, ':') + 1) : $nome;
            $pedido[$curto] = $campo['valor'];
        }

        return $pedido;
    }

    /**
     * `action` e campos do `mainForm` (valor de cada `name`), mais o HTML do form.
     *
     * @return array{action: string, campos: array<string, string>, html: string}|null
     */
    private function formulario(string $html): ?array
    {
        if (! preg_match('/<form\b[^>]*\bid="mainForm"[^>]*>.*?<\/form>/s', $html, $form)
            || ! preg_match('/<form\b[^>]*\baction="([^"]+)"/', $form[0], $acao)) {
            return null;
        }

        $campos = [];

        foreach ($this->inputs($form[0]) as $nome => $campo) {
            if (in_array($campo['tipo'], ['button', 'submit', 'image'], true)) {
                continue;
            }

            $campos[$nome] = $campo['valor'];
        }

        return ['action' => html_entity_decode($acao[1]), 'campos' => $campos, 'html' => $form[0]];
    }

    /** @return array<string, array{valor: string, tipo: string, id: string}> */
    private function inputs(string $html): array
    {
        preg_match_all('/<input\b[^>]*>/i', $html, $tags);
        $campos = [];

        foreach ($tags[0] as $tag) {
            if (! preg_match('/\bname="([^"]+)"/', $tag, $nome)) {
                continue;
            }

            preg_match('/\bvalue="([^"]*)"/', $tag, $valor);
            preg_match('/\btype="([^"]+)"/i', $tag, $tipo);
            preg_match('/\bid="([^"]*)"/', $tag, $id);

            $campos[$nome[1]] = [
                'valor' => html_entity_decode($valor[1] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'tipo' => strtolower($tipo[1] ?? 'text'),
                'id' => $id[1] ?? '',
            ];
        }

        return $campos;
    }

    /** Valor da `<option>` de um `<select>` cujo rótulo/valor satisfaz `$aceita`. */
    private function opcao(string $html, string $select, callable $aceita): ?string
    {
        if (! preg_match('/<select\b[^>]*\bid="'.preg_quote($select, '/').'"[^>]*>(.*?)<\/select>/s', $html, $bloco)) {
            return null;
        }

        preg_match_all('/<option\b[^>]*\bvalue="([^"]*)"[^>]*>([^<]*)<\/option>/', $bloco[1], $opcoes, PREG_SET_ORDER);

        foreach ($opcoes as [, $valor, $rotulo]) {
            if ($valor !== '' && $aceita(trim(html_entity_decode($rotulo, ENT_QUOTES | ENT_HTML5, 'UTF-8')), $valor)) {
                return $valor;
            }
        }

        return null;
    }

    /**
     * Parâmetros do `A4J.AJAX.Submit` de um elemento: o grupo (que vira campo do corpo) e o
     * contêiner (que vira `AJAXREQUEST`).
     *
     * @return array{grupo: string, container: string}|null
     */
    private function a4j(string $html, string $id): ?array
    {
        if (! preg_match('/\bid="'.preg_quote($id, '/').'"[^>]*\bon(?:change|click)="([^"]*)"/', $html, $evento)) {
            return null;
        }

        $js = html_entity_decode($evento[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');

        if (! preg_match("/'similarityGroupingId':'([^']+)'/", $js, $grupo) || ! preg_match("/'containerId':'([^']+)'/", $js, $container)) {
            return null;
        }

        return ['grupo' => $grupo[1], 'container' => $container[1]];
    }

    /** @return list<string> */
    private function mensagens(string $html): array
    {
        preg_match_all('/message:"((?:[^"\\\\]|\\\\.)*)"/', $html, $m);

        return array_map(static fn (string $t): string => trim(html_entity_decode(stripcslashes($t), ENT_QUOTES | ENT_HTML5, 'UTF-8')), $m[1]);
    }

    /** @return list<array{codigo: string, inscricao: string}> */
    private function imoveis(string $html): array
    {
        if (! preg_match('/<table\b[^>]*\bid="mainForm:t-imoveis"[^>]*>(.*?)<\/table>/s', $html, $tabela)) {
            return [];
        }

        preg_match_all('/<tr\b[^>]*>\s*<td\b[^>]*>\s*(\d+)\s*<\/td>\s*<td\b[^>]*>\s*([^<]+?)\s*<\/td>/s', $tabela[1], $linhas, PREG_SET_ORDER);

        return array_map(static fn (array $l): array => ['codigo' => $l[1], 'inscricao' => trim(html_entity_decode($l[2]))], $linhas);
    }

    private function viewState(string $html): ?string
    {
        return preg_match('/name="javax\.faces\.ViewState"[^>]*value="([^"]+)"/', $html, $m) === 1 ? $m[1] : null;
    }

    private function contextPath(string $html): ?string
    {
        return preg_match('/contextPath\s*=\s*"(\/[^"]+\/contribuinte)"/', $html, $m) === 1 ? $m[1] : null;
    }

    private function semSessao(string $caminho): string
    {
        return (string) preg_replace('/;jsessionid=[^?#]*/i', '', $caminho);
    }

    private function host(string $base): string
    {
        $partes = parse_url($base);

        return ($partes['scheme'] ?? 'https').'://'.($partes['host'] ?? '').(isset($partes['port']) ? ':'.$partes['port'] : '');
    }

    private function absoluta(string $caminho, string $host, string $area): string
    {
        if (preg_match('#^https?://#i', $caminho)) {
            return $caminho;
        }

        return str_starts_with($caminho, '/') ? $host.$caminho : $area.'/'.$caminho;
    }

    /** As páginas inteiras vêm em ISO-8859-1; as respostas A4J, em UTF-8. */
    private function utf8(string $corpo): string
    {
        return mb_check_encoding($corpo, 'UTF-8') ? $corpo : mb_convert_encoding($corpo, 'UTF-8', 'ISO-8859-1');
    }

    /**
     * Tipo pelo título do relatório. Sem título reconhecido o status fica `null` e a fonte entrega
     * "emitida, tipo não lido", nunca "Negativa" por suposição.
     */
    private function statusDoTexto(string $texto): ?string
    {
        $t = mb_strtoupper($texto);

        return match (true) {
            preg_match('/POSITIVA COM EFEITOS? DE NEGATIVA/u', $t) === 1 => 'Positiva com efeito de negativa',
            str_contains($t, 'CERTIDÃO POSITIVA') || str_contains($t, 'CERTIDAO POSITIVA') => 'Positiva',
            str_contains($t, 'CERTIDÃO NEGATIVA') || str_contains($t, 'CERTIDAO NEGATIVA') => 'Negativa',
            default => null,
        };
    }

    /**
     * A inscrição aparece no texto como o portal a escreve; ou o PDF a imprime sem os últimos
     * grupos (Divinópolis põe "160521 - Inscrição: 01.036.00246.00136.00002" para
     * `…00002.1`, medido em 30/11/2026), e aí vale só com o código interno do imóvel colado.
     */
    private function textoTemInscricao(string $texto, string $inscricao, string $codigo): bool
    {
        if ($inscricao === '') {
            return false;
        }

        if (preg_match('/(?<![\d.])'.preg_quote($inscricao, '/').'(?![\d])/u', $texto) === 1) {
            return true;
        }

        if ($codigo === '' || preg_match('/(?<!\d)'.preg_quote($codigo, '/').'\s*-\s*Inscri[çc][ãa]o:\s*(\d[\d.\-\/]*\d)/u', $texto, $m) !== 1) {
            return false;
        }

        return str_starts_with($inscricao, $m[1]) && preg_match('/^\D/', substr($inscricao, strlen($m[1]))) === 1;
    }

    /** "Varginha (MG), Segunda-feira, 30 de Novembro de 2026" → 30/11/2026. */
    private function dataPorExtenso(string $texto): ?string
    {
        $meses = ['janeiro' => 1, 'fevereiro' => 2, 'março' => 3, 'marco' => 3, 'abril' => 4, 'maio' => 5, 'junho' => 6,
            'julho' => 7, 'agosto' => 8, 'setembro' => 9, 'outubro' => 10, 'novembro' => 11, 'dezembro' => 12];

        if (preg_match('/\b(\d{1,2}) de ([A-Za-zçÇ]+) de (\d{4})\b/u', $texto, $m) !== 1 || ! isset($meses[mb_strtolower($m[2])])) {
            return null;
        }

        return sprintf('%02d/%02d/%s', (int) $m[1], $meses[mb_strtolower($m[2])], $m[3]);
    }

    private function capturar(string $texto, string $regex): ?string
    {
        return preg_match($regex, $texto, $m) === 1 ? trim($m[1]) : null;
    }

    /** @param array<string, string> $corpo */
    private function pedir(string $metodo, string $url, array $corpo, CookieJar $cookies, int $timeout, ?string $referer = null): ?Response
    {
        try {
            $requisicao = Http::withOptions(['cookies' => $cookies, 'allow_redirects' => true])
                ->timeout($timeout)
                ->withHeaders(array_filter([
                    'User-Agent' => (string) config(
                        'consultas.providers.betha_cidadao_web.user_agent',
                        'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
                    ),
                    'Accept-Language' => 'pt-BR,pt;q=0.9',
                    'Referer' => $referer,
                ]));

            return $metodo === 'POST' ? $requisicao->asForm()->post($url, $corpo) : $requisicao->get($url);
        } catch (\Throwable $e) {
            Log::warning('betha_cidadao_web falhou', ['url' => $url, 'metodo' => $metodo, 'erro' => $e->getMessage()]);

            return null;
        }
    }

    /** @param array<string, mixed> $contexto */
    private function falha(string $status, int $http, string $mensagem, array $contexto = [], bool $origemRespondeu = false): RespostaProvider
    {
        return new RespostaProvider(
            $status,
            $http,
            $contexto + ['mensagem' => $mensagem],
            $mensagem,
            billable: false,
            price: 0.0,
            paginas: $this->paginasColetadas(),
            origemRespondeu: $origemRespondeu,
        );
    }
}
