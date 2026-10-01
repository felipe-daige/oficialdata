<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Providers\Concerns\ColetaPaginasDaOrigem;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * SEF/MG — protesto de dívida ativa estadual (PTA) por CPF/CNPJ/IE, direto na consulta pública do
 * SIARE, no lugar da revenda InfoSimples (`sefaz/mg/protesto`, R$ 0,24 por chamada).
 *
 * Família SPU/CETESB: origem pública e gratuita, sem login, sem captcha (o bloco "Confirmação de
 * Autenticidade" da tela vem VAZIO — medido em 2026-10-01), respondendo pelo IPv4 da VPS.
 *
 *  1. `GET CONSULTA_001?ACAO=VISUALIZAR` — abre a sessão (cookie) e traz o formulário. 🔴 O `value`
 *     de cada `<option>` do tipo de identificação é um OBJETO JAVA SERIALIZADO em base64, não um
 *     código: só serve o que a página acabou de entregar. Hardcode quebra na primeira mudança de
 *     versão do framework deles.
 *  2. `POST CONSULTA_001` com `ACAO=PESQUISAR`, a opção e o documento COM máscara.
 *
 * Desfechos medidos: *"A pesquisa não retornou nenhum PTA nesta data."* é o nada consta (o mesmo
 * texto do `612` da revenda); a tabela `gridProtesto` (PTA · Tipo de Tributo · Responsabilidade)
 * com "N Registros" é o positivo. Qualquer outra tela — inclusive "Erro de ambiente do Framework",
 * que a origem devolve quando o POST chega sem sessão — é `retry`: afirmar que não há protesto com
 * base numa tela de pane seria o falso negativo mais caro.
 *
 * O detalhe de cada PTA (valor, vencimento) NÃO é buscado: a `SefazMgProtestoFonte` persiste só a
 * relação, e a revenda também detalhava um PTA só.
 *
 * A saída imita o envelope da InfoSimples (`data[0].lista_protestos` + `total`), então a fonte
 * normaliza sem ramo novo.
 */
class SiareMgProtestoProvider implements ConsultaProvider
{
    use ColetaPaginasDaOrigem;

    private const NADA_CONSTA = 'não retornou nenhum PTA';

    public function nome(): string
    {
        return 'siare_mg';
    }

    /**
     * @param  array{cpf?:string, cnpj?:string, ie?:string, documento?:string}  $params
     */
    public function consultar(string $slug, array $params): RespostaProvider
    {
        $this->zerarPaginas();

        [$tipo, $numero] = $this->identificacao($params);

        if ($tipo === null) {
            return new RespostaProvider('fatal', 422, ['_faltando' => 'documento'],
                'A consulta de protesto em MG não foi feita: o alvo veio sem CPF/CNPJ válido. O valor volta ao seu saldo.',
                billable: false, price: 0.0);
        }

        $url = (string) config('consultas.providers.siare_mg.base_url');
        $cliente = $this->cliente(new CookieJar, $url);

        try {
            $formulario = $this->decodificar($cliente->get($url.'?ACAO=VISUALIZAR')->body());
        } catch (\Throwable $e) {
            return $this->falha('retry', 0, 'O SIARE (SEF/MG) não respondeu: '.$e->getMessage());
        }

        $opcao = $this->opcao($formulario, $tipo);

        if ($opcao === null) {
            return $this->falha('retry', 200, 'O formulário do SIARE (SEF/MG) veio sem o tipo de identificação.');
        }

        $corpo = ['ACAO' => 'PESQUISAR', 'identificacao' => $opcao, 'numeroIdentificacao' => $numero];

        try {
            $resposta = $cliente->asForm()->post($url, $corpo);
        } catch (\Throwable $e) {
            return $this->falha('retry', 0, 'O SIARE (SEF/MG) não respondeu à pesquisa: '.$e->getMessage());
        }

        $pagina = $this->decodificar($resposta->body());
        // O value serializado não diz nada a quem lê o comprovante; o rótulo sim.
        $publicavel = ['tipo' => $tipo, 'identificacao' => $numero];

        // A origem escreve "n&atilde;o": compara-se o texto, não a marcação.
        if ($resposta->status() === 200 && str_contains(html_entity_decode($pagina, ENT_QUOTES | ENT_HTML5, 'UTF-8'), self::NADA_CONSTA)) {
            $this->coletarPagina('Protesto de PTA — nada consta', 'POST', $url, $publicavel, $resposta);
            $mensagem = 'A pesquisa não retornou nenhum PTA protestado pela SEF/MG para este documento.';

            return new RespostaProvider('nao_encontrado', 200, $this->envelope(612, [], $mensagem),
                $mensagem, billable: false, price: 0.0, paginas: $this->paginasColetadas(), origemRespondeu: true);
        }

        $relacao = $resposta->status() === 200 ? $this->relacao($pagina) : null;

        if ($relacao === null) {
            return $this->falha('retry', $resposta->status(), 'O SIARE (SEF/MG) respondeu a pesquisa num formato não reconhecido.');
        }

        $this->coletarPagina('Protesto de PTA — relação', 'POST', $url, $publicavel, $resposta);

        $data = array_filter([
            'nome' => $relacao['nome'],
            'pta' => $relacao['protestos'][0]['pta'],
            'lista_protestos' => $relacao['protestos'],
            'total' => $relacao['total'],
        ], fn ($v) => $v !== null);

        return new RespostaProvider('sucesso', 200, $this->envelope(200, [$data]),
            billable: false, price: 0.0, paginas: $this->paginasColetadas(), origemRespondeu: true);
    }

    /**
     * @return array{0: ?string, 1: ?string} rótulo da `<option>` e documento com a máscara da origem
     */
    private function identificacao(array $params): array
    {
        $cnpj = preg_replace('/\D/', '', (string) ($params['cnpj'] ?? '')) ?? '';
        $cpf = preg_replace('/\D/', '', (string) ($params['cpf'] ?? '')) ?? '';
        $doc = preg_replace('/\D/', '', (string) ($params['documento'] ?? '')) ?? '';

        $cnpj = $cnpj !== '' ? $cnpj : (strlen($doc) === 14 ? $doc : '');
        $cpf = $cpf !== '' ? $cpf : (strlen($doc) === 11 ? $doc : '');

        if (strlen($cnpj) === 14) {
            return ['CNPJ', vsprintf('%s.%s.%s/%s-%s', [substr($cnpj, 0, 2), substr($cnpj, 2, 3), substr($cnpj, 5, 3), substr($cnpj, 8, 4), substr($cnpj, 12)])];
        }

        if (strlen($cpf) === 11) {
            return ['CPF', vsprintf('%s.%s.%s-%s', [substr($cpf, 0, 3), substr($cpf, 3, 3), substr($cpf, 6, 3), substr($cpf, 9)])];
        }

        return [null, null];
    }

    private function opcao(string $formulario, string $rotulo): ?string
    {
        preg_match_all('/<option value="([^"]+)"\s*>\s*([^<]*?)\s*</i', $formulario, $m, PREG_SET_ORDER);

        foreach ($m as [, $valor, $texto]) {
            if (strcasecmp(trim($texto), $rotulo) === 0) {
                return $valor;
            }
        }

        return null;
    }

    /**
     * @return array{nome: ?string, total: int, protestos: list<array{pta: string, tipo_tributo: string, responsabilidade: string}>}|null
     */
    private function relacao(string $pagina): ?array
    {
        if (preg_match('/([\d.]+)(?:&nbsp;|\s)*Registros/i', $pagina, $total) !== 1) {
            return null;
        }

        // Cada linha de dado abre com o checkbox de seleção; as três células seguintes são a relação.
        $linhas = preg_split('/name="ufw_selecao_registro"/i', $pagina) ?: [];
        array_shift($linhas);

        $protestos = [];
        foreach ($linhas as $linha) {
            $fim = stripos($linha, '</tr>');
            preg_match_all('/<td[^>]*>(.*?)<\/td>/is', $fim === false ? $linha : substr($linha, 0, $fim), $celulas);
            $textos = array_values(array_filter(array_map([$this, 'texto'], $celulas[1]), fn ($t) => $t !== ''));

            if (count($textos) >= 3) {
                $protestos[] = ['pta' => $textos[0], 'tipo_tributo' => $textos[1], 'responsabilidade' => $textos[2]];
            }
        }

        if ($protestos === []) {
            return null;
        }

        $nome = preg_match('/name="pessoaEnvolvidaModel\.nome"[^>]*value="([^"]*)"/i', $pagina, $n) === 1
            ? $this->texto($n[1])
            : '';

        return [
            'nome' => $nome !== '' ? $nome : null,
            'total' => max((int) str_replace('.', '', $total[1]), count($protestos)),
            'protestos' => $protestos,
        ];
    }

    private function texto(string $html): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')), " \u{a0}");
    }

    private function decodificar(string $bytes): string
    {
        return mb_check_encoding($bytes, 'UTF-8') ? $bytes : mb_convert_encoding($bytes, 'UTF-8', 'ISO-8859-1');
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

    private function cliente(CookieJar $jar, string $url): PendingRequest
    {
        return Http::timeout((int) config('consultas.providers.siare_mg.timeout', 30))
            ->withHeaders([
                'User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36',
                'Accept' => 'text/html,application/xhtml+xml',
                'Referer' => $url.'?ACAO=VISUALIZAR',
            ])
            ->withOptions(['cookies' => $jar]);
    }

    private function falha(string $status, int $code, string $mensagem): RespostaProvider
    {
        return new RespostaProvider($status, $code, [], $mensagem, billable: false, price: 0.0);
    }
}
