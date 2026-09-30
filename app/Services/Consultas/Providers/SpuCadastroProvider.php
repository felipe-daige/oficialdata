<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Providers\Concerns\ColetaPaginasDaOrigem;
use App\Services\Consultas\Spu\SpuCadastroParser;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * SPU — cadastro de imóveis da União por CPF/CNPJ do responsável, direto do ASP legado do SPUnet,
 * no lugar da revenda InfoSimples (`sefaz/spu/dados-imoveis`, R$ 0,19 por chamada).
 *
 * Família CETESB/SIAM: origem pública e gratuita, sem login, sem captcha, respondendo a HTTP puro.
 * `billable: false` e `price: 0.0` são declaração — não há provedor no meio nem captcha comprado.
 * Contrato e medições: `docs/plataforma/rpa/spu-dados-imoveis.md`.
 *
 *  1. `GET Cadastro/Cad_Lista{CNPJ|CPF}.asp?...` — a relação de imóveis do responsável. Sem sessão
 *     (medido: o frame abre direto). O `POST` do formulário só redireciona para cá.
 *  2. `GET Cadastro/Cad_DadosBasicos.asp?SelRIP=1&RIP=...` — a ficha do imóvel principal: o do `rip`
 *     pedido quando ele está na relação, senão o primeiro. É o que a revenda também entregava
 *     (relação + ficha do primeiro), e o que `SpuDadosImoveisFonte::mapearSucesso()` lê.
 *
 * 🔴 **Documento sem imóvel não é `200`.** A lista responde `302` para
 * `../Erro.asp?Erro=6020`, cuja tela diz "Não existe imóvel cadastrado para este responsável" — isso
 * é o `nao_encontrado`. QUALQUER outro código de erro ("Problemas com o servidor") é `retry`: afirmar
 * que ninguém ocupa imóvel da União com base numa tela de pane seria o falso negativo mais caro.
 * ⚠️ O `6020` também sai para documento malformado — por isso o documento é validado AQUI antes.
 *
 * A saída imita o envelope da InfoSimples (`data[0]` com `lista_imoveis` + a ficha), então a
 * `SpuDadosImoveisFonte` normaliza sem ramo novo.
 */
class SpuCadastroProvider implements ConsultaProvider
{
    use ColetaPaginasDaOrigem;

    /** Código de erro da origem que significa "nenhum imóvel para este responsável". */
    private const ERRO_SEM_IMOVEL = '6020';

    public function __construct(private SpuCadastroParser $parser = new SpuCadastroParser) {}

    public function nome(): string
    {
        return 'spu_cadastro';
    }

    /**
     * @param  array{cpf?:string, cnpj?:string, documento?:string, rip?:string}  $params
     */
    public function consultar(string $slug, array $params): RespostaProvider
    {
        $this->zerarPaginas();

        $documento = preg_replace('/\D/', '', (string) ($params['cnpj'] ?? $params['cpf'] ?? $params['documento'] ?? '')) ?? '';

        if (strlen($documento) !== 11 && strlen($documento) !== 14) {
            return new RespostaProvider('fatal', 422, ['_faltando' => 'documento'],
                'A consulta à SPU não foi feita: o alvo veio sem CPF/CNPJ válido. O valor volta ao seu saldo.',
                billable: false, price: 0.0);
        }

        $tipo = strlen($documento) === 14 ? 'CNPJ' : 'CPF';
        $base = rtrim((string) config('consultas.providers.spu_cadastro.base_url'), '/');

        $urlLista = "{$base}/Cadastro/Cad_Lista{$tipo}.asp";
        $query = [
            'SelRIP2' => $tipo,
            'SelRIP' => $tipo,
            $tipo => $documento,
            'Parametro' => $tipo,
            'Municipio' => '0000',
            'RIP' => '00000000000',
            'Responsavel' => '000000000',
        ];

        try {
            $lista = $this->cliente($base)->get($urlLista, $query);
        } catch (\Throwable $e) {
            return $this->falha('retry', 0, 'A SPU não respondeu: '.$e->getMessage());
        }

        if ($lista->status() === 302) {
            return $this->redirecionado($base, $lista);
        }

        $pagina = $this->parser->decodificar($lista->body());
        $relacao = $lista->status() === 200 ? $this->parser->lista($pagina) : null;

        if ($relacao === null) {
            return $this->falha('retry', $lista->status(), 'A SPU respondeu a relação de imóveis num formato não reconhecido.');
        }

        $this->coletarPagina('Imóveis da União do responsável', 'GET', $urlLista, $query, $lista);

        if ($relacao['imoveis'] === []) {
            return $this->falha('retry', 200, 'A SPU anunciou imóveis mas a relação veio vazia.');
        }

        $principal = $this->principal($relacao['imoveis'], (string) ($params['rip'] ?? ''));
        $ficha = $this->ficha($base, $principal['rip_digitos']);

        // 🔴 A origem pagina de 60 em 60 (a CEF tem 1.976: a 1ª página traz 60 e um link "Próximos
        // 1916 imóveis"). Trazemos só a 1ª e dizemos o total verdadeiro — contar as linhas da página
        // anunciaria 60 imóveis para quem tem 1.976.
        $data = ($ficha ?? ['rip_imovel' => $principal['rip']]) + [
            'lista_imoveis' => array_map(
                fn (array $i) => ['rip' => $i['rip'], 'endereco' => $i['endereco']],
                $relacao['imoveis'],
            ),
            'total_imoveis' => max($relacao['total'], count($relacao['imoveis'])),
        ];

        // Relação conhecida, ficha não: o imóvel EXISTE e o cliente recebe a relação. Degradar a
        // consulta inteira por causa do detalhe jogaria fora o achado que importa.
        if ($ficha === null) {
            $data['mensagem'] = 'A ficha do imóvel principal não abriu na SPU; a relação de imóveis está completa.';
        }

        return new RespostaProvider('sucesso', 200, $this->envelope(200, [$data], $pagina),
            billable: false, price: 0.0, paginas: $this->paginasColetadas(), origemRespondeu: true);
    }

    /** `302` da lista: `6020` é "nenhum imóvel"; qualquer outro destino é pane da origem. */
    private function redirecionado(string $base, Response $lista): RespostaProvider
    {
        $destino = (string) $lista->header('Location');

        if (preg_match('#Erro\.asp\?Erro=(\d+)#i', $destino, $m) !== 1) {
            return $this->falha('retry', 302, 'A SPU redirecionou a consulta para um destino inesperado.');
        }

        if ($m[1] !== self::ERRO_SEM_IMOVEL) {
            return $this->falha('retry', 302, "A SPU devolveu o erro {$m[1]} (problema no servidor da origem).");
        }

        // A tela de erro só renderiza com `Referer` do próprio cadastro (sem ele redireciona para a
        // home; o `cliente()` já manda). Ela é a evidência do nada consta — falhar em buscá-la não
        // muda o desfecho.
        $url = "{$base}/Erro.asp";
        $query = ['Erro' => self::ERRO_SEM_IMOVEL, 'Funcao' => 'Cadastro'];

        try {
            $this->coletarPagina('Consulta sem imóvel cadastrado', 'GET', $url, $query, $this->cliente($base)->get($url, $query));
        } catch (\Throwable) {
            // sem tela, sem evidência extra
        }

        $mensagem = 'Não existe imóvel da União cadastrado na SPU para este responsável.';

        return new RespostaProvider('nao_encontrado', 200, $this->envelope(612, [], null, $mensagem),
            $mensagem, billable: false, price: 0.0, paginas: $this->paginasColetadas(), origemRespondeu: true);
    }

    /**
     * @param  list<array{rip: string, rip_digitos: string, endereco: string}>  $imoveis
     * @return array{rip: string, rip_digitos: string, endereco: string}
     */
    private function principal(array $imoveis, string $rip): array
    {
        // O RIP digitado leva o DV ("7071 0106508-89", 13 dígitos); a URL da origem usa só os 11.
        $pedido = substr(preg_replace('/\D/', '', $rip) ?? '', 0, 11);

        foreach ($imoveis as $imovel) {
            if ($pedido !== '' && $imovel['rip_digitos'] === $pedido) {
                return $imovel;
            }
        }

        return $imoveis[0];
    }

    /**
     * 🔴 Uma retentativa, com pausa: no lote 814 (3 alvos em 3 workers ao mesmo tempo) a ficha do BB
     * não veio, e a mesma URL abriu normal minutos depois. A relação já está garantida; insistir
     * uma vez é barato e devolve o detalhe que o cliente pagou.
     *
     * @return array<string, mixed>|null
     */
    private function ficha(string $base, string $rip): ?array
    {
        $url = "{$base}/Cadastro/Cad_DadosBasicos.asp";
        $query = ['SelRIP' => '1', 'RIP' => $rip, 'Chama' => 'Nome'];
        $tentativas = max(1, (int) config('consultas.providers.spu_cadastro.tentativas_ficha', 2));

        for ($i = 1; $i <= $tentativas; $i++) {
            if ($i > 1) {
                usleep(max(0, (int) config('consultas.providers.spu_cadastro.pausa_ms', 800)) * 1000);
            }

            try {
                $resposta = $this->cliente($base)->get($url, $query);
            } catch (\Throwable) {
                continue;
            }

            $ficha = $resposta->status() === 200
                ? $this->parser->ficha($this->parser->decodificar($resposta->body()))
                : null;

            if ($ficha !== null) {
                $this->coletarPagina('Ficha do imóvel RIP '.$ficha['rip_imovel'], 'GET', $url, $query, $resposta);

                return $ficha;
            }
        }

        return null;
    }

    /** Envelope no formato da InfoSimples — `code`, `data`, `header.requested_at`. */
    private function envelope(int $code, array $data, ?string $pagina, ?string $mensagem = null): array
    {
        return array_filter([
            'code' => $code,
            'code_message' => $mensagem,
            'data' => $data,
            'header' => [
                'requested_at' => Carbon::now()->toIso8601String(),
                // Hora que a própria SPU carimba no rodapé ("obtidas do Cadastro ... em").
                'carimbo_origem' => $pagina !== null ? $this->parser->carimbo($pagina) : null,
            ],
        ], fn ($v) => $v !== null);
    }

    private function cliente(string $base)
    {
        return Http::timeout((int) config('consultas.providers.spu_cadastro.timeout', 30))
            ->withoutRedirecting()
            ->withHeaders([
                'User-Agent' => (string) config(
                    'consultas.providers.spu_cadastro.user_agent',
                    'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36',
                ),
                'Accept' => 'text/html,application/xhtml+xml',
                'Referer' => "{$base}/Cadastro/Cad_ConsPedido.asp",
            ]);
    }

    private function falha(string $status, int $code, string $mensagem): RespostaProvider
    {
        return new RespostaProvider($status, $code, [], $mensagem, billable: false, price: 0.0);
    }
}
