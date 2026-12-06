<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\RecaptchaV2Cascata;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Providers\Concerns\ColetaPaginasDaOrigem;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * PGE-SP — débitos inscritos na Dívida Ativa do Estado de São Paulo por CPF/CNPJ, direto da consulta
 * pública do Site do Contribuinte (`dividaativa.pge.sp.gov.br/sc/pages/consultas/consultarDebito.jsf`),
 * no lugar da revenda InfoSimples (`pge/sp/divida-ativa`, R$ 0,24). Contrato:
 * `docs/provedores/pge-sp/pge-sp-divida-ativa.md`.
 *
 * JSF 1.x + RichFaces 3.3 (A4J), sem login, com reCAPTCHA v2 comprado pela {@see RecaptchaV2Cascata}.
 * Sequência capturada do Chrome real (2026-10-01):
 *
 *  1. `GET consultarDebito.jsf` → `jsessionid` (na URL do `action` e no cookie), `ViewState` e sitekey.
 *  2. `POST` A4J (`AJAXREQUEST=_viewRoot`) trocando o tipo de pesquisa para CNPJ/CPF — o servidor
 *     guarda o estado da árvore; sem isso o campo do documento não existe no POST seguinte.
 *  3. `POST` "Consultar" com o documento COM máscara, `tiposDebitos*=0` (todos) e o token.
 *     "Recaptcha não validado." → outro token. "Nenhum resultado com os critérios de consulta" →
 *     nada consta. Positivo → resumo `dataTable` (tipo · qtde · origem · valor) + total no rodapé.
 *  4. Para cada tipo: `POST` com o link `dataTable:N:lnkConsultaDebito` → `dataTable2` com as CDAs
 *     (CPF/CNPJ · IE · CDA · referência · inscrição · valor · opções · observação); `POST` "Voltar"
 *     devolve o resumo. Sem captcha nesses passos (mesma sessão). Medido: 1+18+4+4 = 27 CDAs, o
 *     mesmo total que a revenda entregou para o alvo.
 *
 * 🔴 **Tipo que não abre não some.** Se um detalhe falhar, a relação recebe UMA linha daquele tipo
 * pelo resumo (com a quantidade) e a mensagem declara o corte; o total continua o da origem.
 *
 * ⚠️ Em 2026-10-01 o WAF da origem respondeu `451 Acesso bloqueado temporariamente` a uma rajada de
 * `curl` sem User-Agent de navegador; com UA de navegador, horas depois, o IPv4 da VPS passou. Se
 * voltar a bloquear, o egresso ISP (`App\Support\Egresso`) responde igual (medido).
 *
 * `price` = tokens comprados × `custo_captcha`, em R$ — nunca o preço de venda.
 */
class PgeSpDividaAtivaProvider implements ConsultaProvider
{
    use ColetaPaginasDaOrigem;

    private const CAMINHO = '/sc/pages/consultas/consultarDebito.jsf';

    private const FORM = 'consultaDebitoForm';

    public function __construct(private ?RecaptchaV2Cascata $captcha = null) {}

    public function nome(): string
    {
        return 'pge_sp';
    }

    /**
     * @param  array{cpf?:string, cnpj?:string, documento?:string}  $params
     */
    public function consultar(string $slug, array $params): RespostaProvider
    {
        $this->zerarPaginas();

        [$tipo, $documento] = $this->documento($params);

        if ($tipo === null) {
            return new RespostaProvider('fatal', 422, ['_faltando' => 'documento'],
                'A consulta à Dívida Ativa de SP não foi feita: o alvo veio sem CPF/CNPJ válido. O valor volta ao seu saldo.',
                billable: false, price: 0.0);
        }

        $base = rtrim((string) config('consultas.providers.pge_sp.base_url'), '/');
        $pagina = $base.self::CAMINHO;
        $cliente = $this->cliente(new CookieJar, $pagina);
        $custo = (float) config('consultas.providers.pge_sp.custo_captcha', 0.02);
        $gasto = 0.0;

        try {
            $respostaFormulario = $cliente->get($pagina);
        } catch (\Throwable $e) {
            return $this->falha('A Dívida Ativa de SP não respondeu: '.$e->getMessage(), $gasto);
        }

        if (! $respostaFormulario->successful()) {
            return $this->falha("A Dívida Ativa de SP não abriu o formulário (HTTP {$respostaFormulario->status()}).", $gasto);
        }

        $formulario = $respostaFormulario->body();
        $acao = $this->acao($formulario, $base);
        $estado = $this->viewState($formulario);

        // Os `j_idNN` do JSF são gerados pela página e mudam a cada versão dela: em 06/12/2026 o
        // gatilho da troca de tipo passou de `j_id89` para `j_id72` e o "Consultar" de `j_id117`
        // para `j_id100`. Com o id antigo o JSF não reconhece o clique e devolve o próprio
        // formulário (HTTP 200, "formato não reconhecido", captcha comprado à toa). Lidos do HTML.
        $gatilhoTipo = $this->idJsf($formulario, '/\'('.preg_quote(self::FORM, '/').':decLblTipoConsulta:j_id\d+)\'/');
        $botaoConsultar = $this->idJsf($formulario, '/name="('.preg_quote(self::FORM, '/').':j_id\d+)" value="Consultar"/');

        if ($acao === null || $estado === null || $gatilhoTipo === null || $botaoConsultar === null
            || preg_match('/data-sitekey="([^"]+)"/', $formulario, $sitekey) !== 1) {
            return $this->falha('O formulário da Dívida Ativa de SP veio num formato não reconhecido.', $gasto);
        }

        try {
            $ajax = $cliente->asForm()->post($acao, [
                'AJAXREQUEST' => '_viewRoot',
                self::FORM => self::FORM,
                self::FORM.':decTxtTipoConsulta:cdaEtiqueta' => '',
                self::FORM.':modalSelecionarDebitoOpenedState' => '',
                self::FORM.':modalDadosCartorioOpenedState' => '',
                'javax.faces.ViewState' => $estado,
                self::FORM.':decLblTipoConsulta:opcoesPesquisa' => $tipo,
                $gatilhoTipo => $gatilhoTipo,
                'ajaxSingle' => self::FORM.':decLblTipoConsulta:opcoesPesquisa',
            ])->body();
        } catch (\Throwable $e) {
            return $this->falha('A Dívida Ativa de SP não trocou o tipo de pesquisa: '.$e->getMessage(), $gasto);
        }

        $estado = $this->viewState($ajax) ?? $estado;
        $campos = $this->camposDoTipo($ajax, $tipo);
        $comuns = [
            self::FORM => self::FORM,
            self::FORM.':decLblTipoConsulta:opcoesPesquisa' => $tipo,
            $campos['documento'] => $documento,
            $campos['tipos'] => '0',
            self::FORM.':modalSelecionarDebitoOpenedState' => '',
            self::FORM.':modalDadosCartorioOpenedState' => '',
        ];

        $tentativas = max(1, (int) config('consultas.providers.pge_sp.tentativas_captcha', 2));
        $resultado = null;

        for ($i = 1; $i <= $tentativas; $i++) {
            $token = $this->captcha()->resolver($sitekey[1], $pagina);
            $gasto += $custo;

            if ($token === null || $token === '') {
                continue;
            }

            try {
                $resposta = $cliente->asForm()->post($acao, $comuns + [
                    'g-recaptcha-response' => $token,
                    $botaoConsultar => 'Consultar',
                    'javax.faces.ViewState' => $estado,
                ]);
            } catch (\Throwable $e) {
                return $this->falha('A Dívida Ativa de SP não respondeu à consulta: '.$e->getMessage(), $gasto);
            }

            if (str_contains($this->decodificado($resposta->body()), 'Recaptcha não validado')) {
                continue;
            }

            $resultado = $resposta;
            break;
        }

        if ($resultado === null) {
            return $this->falha("O captcha da Dívida Ativa de SP não foi resolvido em {$tentativas} tentativas.", $gasto);
        }

        $html = $resultado->body();
        $publicavel = ['tipo' => $tipo, 'documento' => $documento];
        $resumo = $resultado->status() === 200 ? $this->resumo($html) : null;

        if ($resumo === null && $resultado->status() === 200
            && str_contains($this->decodificado($html), 'Nenhum resultado com os critérios de consulta')) {
            $this->coletarPagina('Dívida Ativa SP: nada consta', 'POST', $pagina, $publicavel, $resultado);
            $mensagem = 'Nenhum débito inscrito na Dívida Ativa do Estado de São Paulo para este documento.';

            return new RespostaProvider('nao_encontrado', 200, $this->envelope(612, [], $mensagem), $mensagem,
                billable: false, price: round($gasto, 4), paginas: $this->paginasColetadas(), origemRespondeu: true);
        }

        if ($resumo === null) {
            return $this->falha("A Dívida Ativa de SP respondeu a consulta num formato não reconhecido (HTTP {$resultado->status()}).", $gasto);
        }

        $this->coletarPagina('Dívida Ativa SP: resumo por tipo de débito', 'POST', $pagina, $publicavel, $resultado);

        [$cdas, $cortados] = $this->detalhar($cliente, $acao, $comuns, $html, $resumo['tipos'], $pagina, $publicavel);

        $data = [
            'devedor' => $resumo['devedor'],
            'cdas_lista' => $cdas,
            'cdas_quantidade' => $resumo['quantidade'],
            'cdas_valor_total' => $resumo['valor_total'],
        ];

        if ($cortados !== []) {
            $data['mensagem'] = 'O detalhe de '.implode(', ', $cortados).' não abriu na origem; esses tipos '
                .'aparecem pelo resumo, com a quantidade e o valor total do tipo.';
        }

        return new RespostaProvider('sucesso', 200, $this->envelope(200, [array_filter($data, fn ($v) => $v !== null)]),
            billable: false, price: round($gasto, 4), paginas: $this->paginasColetadas(), origemRespondeu: true);
    }

    /**
     * Abre o detalhe de cada tipo e volta ao resumo. Tipo que não abre entra pelo resumo.
     *
     * @param  list<array{indice: string, tipo: string, quantidade: int, origem: string, valor: string}>  $tipos
     * @return array{0: list<array<string, mixed>>, 1: list<string>}
     */
    private function detalhar(PendingRequest $cliente, string $acao, array $comuns, string $atual, array $tipos, string $pagina, array $publicavel): array
    {
        $cdas = [];
        $cortados = [];
        $maximo = max(1, (int) config('consultas.providers.pge_sp.max_tipos', 10));
        $quebrou = false;

        foreach ($tipos as $n => $grupo) {
            $linhas = null;

            if (! $quebrou && $n < $maximo && ($estado = $this->viewState($atual)) !== null) {
                $link = self::FORM.":dataTable:{$grupo['indice']}:lnkConsultaDebito";

                try {
                    $detalhe = $cliente->asForm()->post($acao, $comuns + ['javax.faces.ViewState' => $estado, $link => $link]);
                    $linhas = $detalhe->status() === 200 ? $this->cdas($detalhe->body()) : null;

                    if ($linhas !== null) {
                        $this->coletarPagina("Dívida Ativa SP: {$grupo['tipo']}", 'POST', $pagina, $publicavel, $detalhe);
                        $atual = $this->voltar($cliente, $acao, $comuns, $detalhe->body()) ?? '';
                    }
                } catch (\Throwable) {
                    $linhas = null;
                }
            }

            if ($linhas === null) {
                // Sem o detalhe a árvore JSF fica num estado desconhecido: os tipos seguintes também
                // saem pelo resumo, em vez de clicar no escuro.
                $quebrou = true;
                $cortados[] = $grupo['tipo'];
                $cdas[] = [
                    'tipo' => $grupo['tipo'],
                    'origem' => $grupo['origem'],
                    'quantidade' => $grupo['quantidade'],
                    'valor_atualizado' => $grupo['valor'],
                    'normalizado_valor_atualizado' => $this->valor($grupo['valor']),
                    'observacao' => 'Detalhe do tipo não aberto; linha consolidada do resumo.',
                ];

                continue;
            }

            foreach ($linhas as $linha) {
                $cdas[] = ['tipo' => $grupo['tipo'], 'origem' => $grupo['origem']] + $linha;
            }
        }

        return [$cdas, $cortados];
    }

    private function voltar(PendingRequest $cliente, string $acao, array $comuns, string $detalhe): ?string
    {
        if (preg_match('/name="('.preg_quote(self::FORM, '/').':j_id\d+)" value="Voltar"/', $detalhe, $botao) !== 1
            || ($estado = $this->viewState($detalhe)) === null) {
            return null;
        }

        $resposta = $cliente->asForm()->post($acao, $comuns + ['javax.faces.ViewState' => $estado, $botao[1] => 'Voltar']);

        return $resposta->status() === 200 && str_contains($resposta->body(), 'lnkConsultaDebito') ? $resposta->body() : null;
    }

    /**
     * @return array{devedor: ?string, quantidade: int, valor_total: ?float, tipos: list<array{indice: string, tipo: string, quantidade: int, origem: string, valor: string}>}|null
     */
    private function resumo(string $html): ?array
    {
        if (preg_match('/<table[^>]*id="'.self::FORM.':dataTable"[^>]*>(.*?)<\/table><\/span>/s', $html, $tabela) !== 1) {
            return null;
        }

        $tipos = [];

        foreach ($this->linhas($tabela[1], self::FORM.':dataTable') as $linha) {
            if (preg_match('/dataTable:(\d+):lnkConsultaDebito"[^>]*>([^<]*)<\/a>/', $linha, $link) !== 1) {
                continue;
            }

            $textos = array_map([$this, 'texto'], $this->celulas($linha));

            $tipos[] = [
                'indice' => $link[1],
                'tipo' => $this->texto($link[2]),
                'quantidade' => (int) ($textos[count($textos) - 3] ?? 0),
                'origem' => $textos[count($textos) - 2] ?? '',
                'valor' => $textos[count($textos) - 1] ?? '',
            ];
        }

        if ($tipos === []) {
            return null;
        }

        preg_match_all('/<td class="rich-table-footercell[^"]*"[^>]*>(.*?)<\/td>/s', $tabela[1], $rodape);
        $rodape = array_map([$this, 'texto'], $rodape[1]);
        $quantidade = array_sum(array_column($tipos, 'quantidade'));
        $valorTotal = null;

        foreach ($rodape as $k => $celula) {
            if (str_starts_with($celula, 'Débitos') && is_numeric($rodape[$k + 1] ?? null)) {
                $quantidade = (int) $rodape[$k + 1];
            }
            if (str_starts_with($celula, 'Valor Total Atualizado')) {
                $valorTotal = $this->valor($rodape[$k + 1] ?? '');
            }
        }

        $devedor = preg_match('/Devedor:\s*<\/span><\/td>\s*<td>([^<]*)<\/td>/', $html, $d) === 1 ? $this->texto($d[1]) : null;

        return ['devedor' => $devedor ?: null, 'quantidade' => $quantidade, 'valor_total' => $valorTotal, 'tipos' => $tipos];
    }

    /** @return list<array<string, mixed>>|null */
    private function cdas(string $html): ?array
    {
        // Do início do corpo em diante, sem procurar o `</tbody>`: a tabela aninhada da observação
        // fecha o dela antes. As linhas são filtradas pelo id das células da própria tabela.
        $inicio = strpos($html, '<tbody id="'.self::FORM.':dataTable2:tb">');

        if ($inicio === false) {
            return null;
        }

        $cdas = [];

        foreach ($this->linhas(substr($html, $inicio), self::FORM.':dataTable2') as $linha) {
            $t = array_map([$this, 'texto'], $this->celulas($linha));

            if (count($t) < 6) {
                continue;
            }

            $documento = preg_replace('/\D/', '', $t[0]) ?? '';
            $cdas[] = array_filter([
                strlen($documento) === 11 ? 'cpf' : 'cnpj' => $t[0],
                'inscricao_estadual' => $t[1],
                'cda' => $t[2],
                'referencia' => $t[3],
                'data_inscricao' => $t[4],
                'valor_atualizado' => $t[5],
                'normalizado_valor_atualizado' => $this->valor($t[5]),
                'observacao' => $t[7] ?? '',
            ], fn ($v) => $v !== null && $v !== '');
        }

        return $cdas === [] ? null : $cdas;
    }

    /**
     * Linhas de uma tabela RichFaces. 🔴 Split pela marca da linha, não regex até `</tr>`/`</tbody>`:
     * a célula de observação traz uma tabela ANINHADA ("Dados do Cartório"), cujo fechamento cortava
     * o detalhe de 18 CDAs em 1. Só ficam as linhas cuja 1ª célula é da tabela pedida.
     *
     * @return list<string>
     */
    private function linhas(string $html, string $tabela): array
    {
        $partes = preg_split('/<tr class="rich-table-row\b/', $html) ?: [];
        array_shift($partes);
        $propria = '/^[^>]*>\s*<td class="rich-table-cell[^"]*" id="'.preg_quote($tabela, '/').':\d+:/';

        return array_values(array_filter($partes, fn (string $linha) => preg_match($propria, $linha) === 1));
    }

    /** @return list<string> conteúdo de cada `rich-table-cell` da linha, aninhamentos inclusos */
    private function celulas(string $linha): array
    {
        $partes = preg_split('/<td class="rich-table-cell\b/', $linha) ?: [];
        array_shift($partes);

        return array_map(function (string $parte): string {
            $inicio = strpos($parte, '>');
            $fim = strrpos($parte, '</td>');

            return substr($parte, $inicio === false ? 0 : $inicio + 1, $fim === false ? null : $fim - ($inicio + 1));
        }, $partes);
    }

    /** @return array{documento: string, tipos: string} nomes dos campos que a troca de tipo criou */
    private function camposDoTipo(string $ajax, string $tipo): array
    {
        $prefixo = self::FORM.':decTxtTipoConsulta:';
        $sufixo = $tipo === 'CPF' ? 'Cpf' : 'Cnpj';

        $documento = preg_match('/name="('.preg_quote($prefixo, '/').'(?:cpf|cnpj))"/i', $ajax, $d) === 1
            ? $d[1] : $prefixo.strtolower($tipo);
        $tipos = preg_match('/name="('.preg_quote($prefixo, '/').'tiposDebitos\w*)"/', $ajax, $t) === 1
            ? $t[1] : $prefixo.'tiposDebitos'.$sufixo;

        return ['documento' => $documento, 'tipos' => $tipos];
    }

    /** @return array{0: ?string, 1: ?string} */
    private function documento(array $params): array
    {
        $digitos = preg_replace('/\D/', '', (string) ($params['cnpj'] ?? $params['cpf'] ?? $params['documento'] ?? '')) ?? '';

        return match (strlen($digitos)) {
            14 => ['CNPJ', vsprintf('%s.%s.%s/%s-%s', [substr($digitos, 0, 2), substr($digitos, 2, 3), substr($digitos, 5, 3), substr($digitos, 8, 4), substr($digitos, 12)])],
            11 => ['CPF', vsprintf('%s.%s.%s-%s', [substr($digitos, 0, 3), substr($digitos, 3, 3), substr($digitos, 6, 3), substr($digitos, 9)])],
            default => [null, null],
        };
    }

    private function acao(string $html, string $base): ?string
    {
        return preg_match('/<form id="'.self::FORM.'"[^>]*action="([^"]+)"/', $html, $m) === 1
            ? $base.html_entity_decode($m[1])
            : null;
    }

    private function idJsf(string $html, string $padrao): ?string
    {
        return preg_match($padrao, $html, $m) === 1 ? $m[1] : null;
    }

    private function viewState(string $html): ?string
    {
        return preg_match('/name="javax\.faces\.ViewState"[^>]*value="([^"]*)"/', $html, $m) === 1 ? $m[1] : null;
    }

    private function valor(string $br): ?float
    {
        $limpo = str_replace(['.', ','], ['', '.'], trim($br));

        return is_numeric($limpo) ? (float) $limpo : null;
    }

    private function decodificado(string $html): string
    {
        return html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    private function texto(string $html): string
    {
        // A célula do link traz o JS do RichFaces inline: `strip_tags` manteria o código como texto.
        $semScript = (string) preg_replace('#<script\b.*?</script>#is', '', $html);

        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($semScript), ENT_QUOTES | ENT_HTML5, 'UTF-8')), " \u{a0}");
    }

    /** Envelope no formato da InfoSimples — `code`, `data`, `header.requested_at`. */
    private function envelope(int $code, array $data, ?string $mensagem = null): array
    {
        return array_filter([
            'code' => $code,
            'code_message' => $mensagem,
            'data' => $data,
            'header' => ['requested_at' => Carbon::now()->toIso8601String()],
        ], fn ($v) => $v !== null);
    }

    private function cliente(CookieJar $jar, string $pagina): PendingRequest
    {
        return Http::timeout((int) config('consultas.providers.pge_sp.timeout', 20))
            ->withHeaders([
                // UA de navegador: sem ele o WAF da origem já respondeu 451 (2026-10-01).
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36',
                'Accept' => 'text/html,application/xhtml+xml',
                'Accept-Language' => 'pt-BR,pt;q=0.9',
                'Referer' => $pagina,
            ])
            ->withOptions(['cookies' => $jar]);
    }

    private function captcha(): RecaptchaV2Cascata
    {
        return $this->captcha ??= app(RecaptchaV2Cascata::class);
    }

    private function falha(string $mensagem, float $gasto): RespostaProvider
    {
        return new RespostaProvider('retry', 0, [], $mensagem, billable: false, price: round($gasto, 4));
    }
}
