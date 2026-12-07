<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\Contracts\EspecificacaoApi;
use App\Services\Api\JustificativaOrcamento;
use App\Services\Consultas\Aplicabilidade\AplicabilidadeMatriz;
use App\Services\Consultas\Aplicabilidade\Modo;
use App\Support\Api\CamposDeAlvo;
use App\Support\Api\RespostaApi;
use App\Support\Cnpj;
use App\Support\Cpf;
use App\Support\Documento;
use App\Support\EscopoConsulta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * `POST /v1/orcamento/{slug}` — quanto custa, e sai mesmo? Sem executar e sem cobrar.
 *
 * §3.1 de docs/plataforma/api/padrao-de-implementacao.md: **é obrigatório**, e não conveniência.
 * O preço da Pesquisa Prévia varia 16× entre UFs (SP R$ 7,62 × RJ R$ 122,39) — sem orçamento, o
 * cliente só descobre o custo na fatura, e fonte de preço dinâmico fica invendável por API.
 *
 * 🔴 O slug está na ROTA, não no payload: quem responde por um escopo é o endpoint, e escopo
 * derivado do que o cliente manda é escopo que o cliente escolhe. Uma rota por fonte é registrada
 * a partir do {@see CatalogoApisProprias} em `routes/api_publica.php`.
 *
 * A pergunta "roda neste alvo?" é respondida pela MESMA matriz de aplicabilidade da tela
 * ({@see AplicabilidadeMatriz}) e o preço pelo MESMO `precificar()` que debita. Uma segunda conta
 * aqui divergiria da fatura na primeira mudança de margem — que é o defeito que o orçamento
 * existe para não ter.
 */
class OrcamentoController extends Controller
{
    public function __construct(
        private readonly CatalogoApisProprias $catalogo,
        private readonly CatalogoFontesAvulsas $fontes,
        private readonly AplicabilidadeMatriz $matriz,
        private readonly JustificativaOrcamento $justificativa,
    ) {}

    public function __invoke(Request $request, string $slug): JsonResponse
    {
        $spec = $this->catalogo->porSlug($slug);
        $chaveFonte = $spec?->chaveFonte();

        if ($spec === null || $chaveFonte === null) {
            // Rota registrada para uma API que saiu do catálogo (ou nasceu sem fonte no motor).
            // 404 de ROTA, que é transporte — não é "nada consta".
            return RespostaApi::erroTransporte(404, 'Consulta não encontrada.', [
                "Não existe API publicada com o slug `{$slug}`.",
            ], $request);
        }

        // Mesmo gate do endpoint que cobra: orçar uma consulta que não se pode pedir é responder
        // preço de porta fechada. Ver `EspecificacaoApi::integravel()`.
        if (! app(\App\Services\Api\CatalogoApisProprias::class)->abertaPara($spec, \Illuminate\Support\Facades\Auth::guard('sanctum')->user())) {
            return RespostaApi::erroTransporte(404, 'Consulta ainda não integrável.', [
                "A API `{$slug}` está publicada no catálogo, mas ainda não tem endpoint de consulta.",
                'O preço dela já está publicado em /app/apis, esta rota só responde quando a consulta abrir.',
            ], $request);
        }

        /** @var Account $conta */
        $conta = Auth::guard('sanctum')->user();
        $userId = (int) $conta->owner_user_id;

        if (str_starts_with((string) $chaveFonte, 'tjgo_projudi_processos')) {
            $request->validate(['pagina' => ['sometimes', 'integer', 'min:1', 'max:40'],
                'status_processo' => ['nullable', 'in:arquivado']]);
        }
        $validado = $request->validate($this->regras());

        $documento = Documento::normalizar((string) $validado['cpf_cnpj']) ?? '';
        $tipoPessoa = strlen($documento) === 14 ? 'PJ' : 'PF';
        $valido = $tipoPessoa === 'PJ' ? Cnpj::valido($documento) : Cpf::valido($documento);

        if (! $valido) {
            // Passo 2 da §1.3: payload malformado morre ANTES de qualquer efeito. Documento
            // inválido que passasse daqui viraria um `606` FATURADO na origem.
            return RespostaApi::erroTransporte(422, 'Documento inválido.', [
                'O `cpf_cnpj` precisa ser um CPF (11 dígitos) ou CNPJ (14 dígitos) válido.',
            ], $request);
        }

        $alvo = $this->alvoDoPayload($request, $documento, $tipoPessoa, $spec);

        // 🔴 `Modo::EXECUCAO`: é o único modo que cota preço real na origem e enxerga pedido
        // vigente. Orçar em `PREVIEW` devolveria o piso de vitrine — e um piso é exatamente o que
        // este endpoint existe para não entregar a quem vai pagar o valor cheio.
        $matriz = $this->matriz->montar([$chaveFonte], [$alvo], Modo::EXECUCAO);
        $exclusoes = $matriz->exclusoesDe($alvo);
        $aplicavel = in_array($chaveFonte, $matriz->fontesDe($alvo), true);

        $preco = $aplicavel ? $this->fontes->precificar([$chaveFonte], $userId, $alvo) : null;

        // Cota do plano pela API (cartório desde 2026-10-15, toda fonte desde 2026-10-16): o débito
        // aplica a cota (`ExecutarLoteAvulsoService::aplicarFranquia`), então o orçamento lê a MESMA
        // cota — sem isto anunciaria um preço que a fatura não cobra. Só lê, não reserva.
        $dono = $preco !== null ? \App\Models\User::find($userId) : null;
        $coberta = false;
        if ($dono !== null) {
            $chaveAlvo = \App\Services\Consultas\Aplicabilidade\Matriz::chaveDe($alvo);
            $franquia = app(\App\Services\Consultas\ExecutarLoteAvulsoService::class)
                ->aplicarFranquia($dono, [$chaveAlvo => $preco], [], [$chaveAlvo => $alvo]);
            $preco = $franquia['precos_por_alvo'][$chaveAlvo];
            $coberta = $franquia['cobertas'] !== [];
        }
        $explicacao = $this->justificativa->apresentar($chaveFonte, $dono, $preco, $coberta);

        // Certidão do TJMG é por comarca e ela é DEDUZIDA do `municipio`: o orçamento devolve qual
        // seria pesquisada, para o integrador conferir de graça antes de protocolar um ato que não
        // tem desfazer. Só aparece nas fontes por comarca; nas demais a chave nem existe.
        $fonte = app(\App\Services\Consultas\FonteRegistry::class)->get($chaveFonte);
        $comarca = $fonte instanceof \App\Services\Consultas\Fontes\Advocacia\CertidaoTjmgFonte
            ? $fonte->comarcaDoAlvo($alvo)
            : null;

        return RespostaApi::sucessoSemCobranca([[
            'consulta' => [
                'slug' => $spec->slug(),
                'nome' => $spec->nome(),
                'estado' => $spec->estado(),
                'metodo' => $spec->metodo(),
                'caminho' => $spec->caminho(),
                'versao' => $spec->versao(),
            ],
            'alvo' => [
                // Nunca o documento inteiro de volta: a resposta vai para log de cliente também.
                // Os 4 últimos bastam para ele casar o orçamento com o pedido que fez.
                'documento' => '***'.substr($documento, -4),
                'tipo_pessoa' => $tipoPessoa,
                'uf' => $alvo[EscopoConsulta::CAMPO_UF] ?: null,
                ...($comarca !== null ? ['comarca' => $comarca['nome'], 'comarca_id' => $comarca['id']] : []),
            ],
            // A resposta do orçamento é 200 mesmo quando NÃO se vende: a pergunta foi respondida.
            // Quem diz o desfecho é este par, e não o status HTTP (invariante 2).
            'disponivel' => $aplicavel,
            'motivo' => $aplicavel ? null : $this->motivo($exclusoes),
            'motivo_codigo' => $aplicavel ? null : ($exclusoes[$chaveFonte]['motivo'] ?? null),
            'campos_faltando' => $aplicavel ? [] : array_values((array) ($exclusoes[$chaveFonte]['campos'] ?? [])),
            'preco' => [
                // `null` quando não se vende. Zero seria "de graça", que é a leitura errada — e é
                // a mesma confusão do emolumento R$ 0,00 do MA, que significa DESCONHECIDO.
                'total' => $preco === null ? null : (float) $preco['total'],
                'moeda' => 'BRL',
                // Preço de repasse sem cotação vira piso; a resposta diz qual dos dois é.
                'estimado' => $preco !== null && $this->fontes->temPrecoDinamico([$chaveFonte]),
                'desconto_plano_percentual' => (float) ($preco['desconto_plano_percentual'] ?? 0),
                'motivo' => $explicacao['motivo'],
                'justificativa' => $explicacao['justificativa'],
                'piso_minimo_aplicado' => $explicacao['piso_minimo_aplicado'],
            ],
            'cota' => $explicacao['cota'],
            // Desconto por volume no mês (07/12/2026): onde a conta está, para o integrador prever o
            // preço dos próximos pedidos. `null` = fonte fora das faixas. Fotografia: não ocupa posição.
            'volume_mensal' => $preco === null ? null : $this->volumeMensal((int) $userId, (string) $chaveFonte),
            // Invariante 7: o que não foi medido é `null`, e a doc escreve "não medido".
            'limites' => $spec->limites(),
        ]], $request);
    }

    /** @return array{contador: string, no_mes: int, faixa: string, proxima_faixa_em: int|null}|null */
    private function volumeMensal(int $userId, string $chaveFonte): ?array
    {
        $eixo = match (true) {
            in_array($chaveFonte, \App\Support\Consultas\PrecoOnr::FONTES_COM_TAXA, true) => \App\Support\Consultas\EixoFranquia::VOLUME_CARTORIO,
            $this->fontes->publicadaNaApi($chaveFonte) && \App\Support\Api\FaixaPrecoApi::contaNoVolume($chaveFonte) => \App\Support\Consultas\EixoFranquia::VOLUME_API,
            default => null,
        };
        $dono = $eixo === null ? null : \App\Models\User::find($userId);
        if ($dono === null) {
            return null;
        }
        $noMes = app(\App\Services\Consultas\VolumeMensal::class)->noMes($dono, $eixo);

        return [
            'contador' => $eixo === \App\Support\Consultas\EixoFranquia::VOLUME_CARTORIO ? 'cartorio' : 'consultas',
            'no_mes' => $noMes,
            'faixa' => \App\Services\Consultas\VolumeMensal::faixa($eixo, $noMes + 1),
            'proxima_faixa_em' => \App\Services\Consultas\VolumeMensal::proximaFaixaEm($eixo, $noMes + 1),
        ];
    }

    /**
     * Regras do payload. `cpf_cnpj` é o único obrigatório universal; o resto do alvo é opcional
     * aqui porque a matriz já responde, com nome e campo, o que faltou — e responder "falta a UF"
     * com um orçamento é mais útil ao cliente do que um 422 seco.
     *
     * @return array<string, mixed>
     */
    private function regras(): array
    {
        return [
            'cpf_cnpj' => ['required', 'string', 'max:20'],
            'uf' => ['nullable', 'string', \App\Support\Uf::regra('UF da consulta')],
            'municipio' => ['nullable', 'string', 'max:80'],
        ];
    }

    /**
     * Monta o alvo no formato que a matriz e o `precificar()` já entendem — o MESMO de
     * `ConsultaController::contextoDePreco`, porque orçar num formato próprio é orçar outra coisa.
     *
     * 🔴 Os campos de endereçamento saem do {@see CamposDeAlvo}, a mesma lista que o endpoint que
     * COBRA usa. Enquanto os dois montavam a sua, o parâmetro OPCIONAL publicado pela spec (o
     * `imovel_finalidade` das duas do RI Digital) chegava ao executar e sumia aqui: o orçamento
     * respondia sobre um alvo que não era o que seria executado.
     *
     * @return array<string, mixed>
     */
    private function alvoDoPayload(Request $request, string $documento, string $tipoPessoa, ?EspecificacaoApi $spec = null): array
    {
        $alvo = [
            // `tipo`/`id` são a identidade do alvo DENTRO da matriz (`Matriz::chaveDe`). Aqui não
            // há cadastro: o orçamento não cria participante nem cliente.
            'tipo' => 'orcamento',
            'id' => 0,
            'documento' => $documento,
            'tipo_pessoa' => $tipoPessoa,
        ];

        // 🔴 As chaves decididas pelo SERVIDOR entram DEPOIS do payload, nunca antes. `array_merge`
        // deixa o segundo vencer, e `canal`/`user_id` decidem QUANTO se cobra e de QUEM: se um dia
        // uma spec publicar um parâmetro com um desses nomes, o cliente escolheria a própria margem
        // (ou o próprio pagador) mandando um campo. Nenhuma publica hoje — e é justamente por isso
        // que a ordem tem de ser esta, antes de alguém publicar sem perceber.
        return array_merge($alvo, CamposDeAlvo::daRequisicao($request, $spec), [
            // Sem `user_id` o orçamento sairia no tier mais caro — e o cliente veria um preço acima
            // do que a fatura dele cobra.
            'user_id' => (int) (Auth::guard('sanctum')->user()?->owner_user_id ?? 0),
            // 🔴 O MESMO canal do endpoint que cobra. É esta linha que faz o orçamento e a fatura
            // dizerem o mesmo número.
            'canal' => \App\Support\Consultas\MargemOnrResolver::CANAL_API,
            // 🔴 Documento oficial é PEDIDO, e por isso decidido pelo servidor como `canal` e
            // `user_id`: ele soma R$ 0,10 ({@see \App\Support\Api\FaixaPrecoApi::taxaDoDocumento})
            // e, sem ele, nada é arquivado. Lido por nome próprio do payload, nunca por
            // `CamposDeAlvo`, senão uma spec que publicasse um parâmetro com este nome deixaria o
            // cliente escolher se paga a taxa.
            'documento_oficial' => $request->boolean('documento_oficial'),
        ]);
    }

    /** @param  array<string, array{motivo: string, detalhe: string, campos: list<string>}>  $exclusoes */
    private function motivo(array $exclusoes): string
    {
        $detalhe = trim((string) (reset($exclusoes)['detalhe'] ?? ''));

        return $detalhe !== '' ? $detalhe : 'Esta consulta não se aplica ao alvo informado.';
    }
}
