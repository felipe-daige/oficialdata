<?php

namespace App\Services\Consultas;

use App\Http\Controllers\Dashboard\ConsultaController;
use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\Participante;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Contracts\FonteNaoIdempotente;
use App\Support\Documento;
use App\Support\NomeFonte;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * "Tentar novamente" das fontes que falharam POR NOSSA CONTA e já voltaram ao saldo: um clique,
 * um modal com o preço, e a consulta sai de novo — sem passar pela tela de seleção.
 *
 * Nasceu do lote #1155 (20/11/2026): CNDT emitida, PDF mal lido do nosso lado (`fatal`, estornado).
 * A reconsulta com desconto ({@see RetryConsultaService}) não cobre `fatal` de propósito, e o único
 * caminho era "Consultar novamente", que abre a tela de Consultas para EDITAR — e com a fonte fora
 * do catálogo naquele minuto, a tela pedia para escolher a fonte de novo. A Clara não tinha caminho
 * nenhum.
 *
 * O que entra (por par alvo × fonte), e o porquê de cada corte:
 *  - falha `fatal`/`interno` (as retry/erro_participante já têm a reconsulta com desconto);
 *  - `reconsulta_util` do código: 601 (configuração nossa), 606 (integração desatualizada, e
 *    FATURADO), 620 (dados do alvo) falhariam idêntico — oferecer seria vender a mesma falha;
 *  - fonte disponível AGORA para a conta (`chavesDisponiveis`: disjuntor, pausa, depósito);
 *  - nunca cartório nem fonte não idempotente: repetir protocola outro ato e paga emolumento de
 *    novo — essas seguem no suporte, como no {@see RetryConsultaService};
 *  - nunca fonte sensível: pede finalidade declarada, e o modal não é lugar de LGPD.
 *
 * 🔴 Não há caminho de dinheiro aqui. Cotar e executar chamam os MESMOS métodos da tela
 * (`calcularCustoFontes` e `executarFontes`, com `pedido_busca` para a idempotência), como a
 * {@see \App\Services\Assistente\CestaConsulta}: preço, cota, saldo e estorno são os de lá. O lote é
 * NOVO — o histórico do que falhou fica intacto — e o preço é o da consulta, não o com desconto: o
 * valor da falha já voltou inteiro.
 *
 * Só oferece quando todos os alvos afetados falharam NAS MESMAS fontes. `executarFontes` roda
 * fontes × alvos; com conjuntos diferentes, a união refaria (e cobraria) o que já deu certo.
 */
class TentarNovamenteLote
{
    /** Classes de falha que a reconsulta com desconto não cobre e que podem mudar ao repetir. */
    private const MOTIVOS = ['fatal', 'interno'];

    public function __construct(
        private RetryConsultaService $retry,
        private FonteRegistry $registry,
        private CatalogoFontesAvulsas $catalogo,
        private ReconsultaPelaTela $reconsulta,
    ) {}

    /**
     * @param  array<string, mixed>|null  $pendentes  `RetryConsultaService::pendentesRetry` já calculado na página
     * @return array{fontes: list<string>, fontes_nomes: list<string>, alvos: list<array{tipo: string, id: int, nome: string, documento: string, tipo_pessoa: string}>, dados_pf: list<array<string, mixed>>}|null
     */
    public function oferta(ConsultaLote $lote, int $userId, ?array $pendentes = null): ?array
    {
        if ((int) $lote->user_id !== $userId
            || ! $lote->ehAvulsoPorFontes()
            || $lote->origem === ConsultaLote::ORIGEM_API
            || in_array($lote->status, [ConsultaLote::STATUS_PENDENTE, ConsultaLote::STATUS_PROCESSANDO], true)) {
            return null;
        }

        $pendentes ??= $this->retry->pendentesRetry($lote);
        $disponiveis = $this->catalogo->chavesDisponiveis(userId: $userId);

        $porAlvo = [];
        foreach ((array) ($pendentes['inelegiveis'] ?? []) as $falha) {
            $chave = (string) ($falha['fonte'] ?? '');
            if (! in_array($falha['motivo'] ?? null, self::MOTIVOS, true)
                || ! $this->retry->reconsultaUtil((int) ($falha['codigo'] ?? 0), $chave)
                || ! in_array($chave, $disponiveis, true)
                || ! $this->repetivel($chave)) {
                continue;
            }
            $porAlvo[$falha['alvo_tipo'].':'.(int) $falha['alvo_id']][$chave] = true;
        }
        if ($porAlvo === []) {
            return null;
        }

        $conjuntos = array_unique(array_map(function (array $fontes) {
            $chaves = array_keys($fontes);
            sort($chaves);

            return implode(',', $chaves);
        }, $porAlvo));
        if (count($conjuntos) !== 1) {
            return null;
        }
        $fontes = explode(',', (string) reset($conjuntos));

        $alvos = $this->alvosDaCarteira(array_keys($porAlvo), $userId);
        if ($alvos === []) {
            return null;
        }

        $contexto = (array) ($this->reconsulta->contexto($lote->id, $userId)['por_alvo'] ?? []);
        $dadosPf = array_map(fn (array $alvo) => ['tipo' => $alvo['tipo'], 'id' => $alvo['id']]
            + (array) ($contexto[$alvo['tipo'].':'.$alvo['id']] ?? []), $alvos);

        return [
            'fontes' => $fontes,
            'fontes_nomes' => array_map(fn (string $chave) => NomeFonte::de($chave), $fontes),
            'alvos' => $alvos,
            'dados_pf' => $dadosPf,
        ];
    }

    /**
     * O preço que a tela de Consultas mostraria agora. Não cobra.
     *
     * @return array{0: int, 1: array<string, mixed>}
     */
    public function cotar(Request $request, array $oferta): array
    {
        $tipos = array_values(array_unique(array_column($oferta['alvos'], 'tipo_pessoa')));
        $linhas = [];
        foreach ($oferta['alvos'] as $i => $alvo) {
            $linhas[] = ['tipo_pessoa' => $alvo['tipo_pessoa'], 'documento' => $alvo['documento']] + $oferta['dados_pf'][$i];
        }

        [$status, $c] = $this->chamarTela($request, 'calcularCustoFontes', [
            'fontes' => $oferta['fontes'], 'quantidade' => count($oferta['alvos']),
            'tipos_pessoa' => $tipos, 'dados_pf' => $linhas,
        ]);
        if ($status !== 200 || ! ($c['success'] ?? false)) {
            return [$status === 200 ? 422 : $status, ['message' => (string) ($c['error'] ?? 'Não foi possível calcular o preço agora.')]];
        }

        return [200, [
            'custo_total_reais' => (float) ($c['custo_total_reais'] ?? 0),
            'preco_estimado' => (bool) ($c['preco_estimado'] ?? false),
            'na_cota' => is_array($c['franquia_celulas_cobertas'] ?? null)
                ? count($c['franquia_celulas_cobertas'])
                : (int) ($c['franquia_celulas_cobertas'] ?? 0),
            'saldo_disponivel_reais' => (float) ($c['saldo_disponivel_reais'] ?? 0),
            'saldo_suficiente' => (bool) ($c['saldo_suficiente'] ?? false),
        ]];
    }

    /**
     * O clique que gasta. `pedido` é o UUID do modal aberto: clique duplo e rede que reenvia caem no
     * mesmo lote (`pedido_busca` da tela), e uma tentativa futura, com modal novo, é pedido novo.
     *
     * @return array{0: int, 1: array<string, mixed>}
     */
    public function executar(Request $request, array $oferta, string $pedido): array
    {
        $ids = ['participante' => [], 'cliente' => []];
        foreach ($oferta['alvos'] as $alvo) {
            $ids[$alvo['tipo']][] = $alvo['id'];
        }

        [$status, $execucao] = $this->chamarTela($request, 'executarFontes', array_filter([
            'participante_ids' => $ids['participante'],
            'cliente_ids' => $ids['cliente'],
        ]) + [
            'fontes' => $oferta['fontes'],
            'tab_id' => $pedido,
            'pedido_busca' => $pedido,
            'dados_pf' => $oferta['dados_pf'],
        ]);
        if ($status !== 200 || ! ($execucao['success'] ?? false)) {
            return [$status === 200 ? 422 : $status, [
                'message' => (string) ($execucao['error'] ?? 'Não foi possível iniciar a consulta.'),
                'lote_id' => $execucao['consulta_lote_id'] ?? null,
            ]];
        }

        $loteId = (int) $execucao['consulta_lote_id'];

        return [200, [
            'lote_id' => $loteId,
            'url' => route('app.consulta.lote.show', ['id' => $loteId], false),
            'valor_cobrado_reais' => (float) ($execucao['valor_cobrado_reais'] ?? 0),
        ]];
    }

    private function repetivel(string $chave): bool
    {
        $fonte = $this->registry->get($chave);

        return $fonte !== null
            && ! $fonte instanceof FonteNaoIdempotente
            && ! $this->catalogo->temPrecoDinamico([$chave])
            && ! $this->catalogo->selecaoTemSensivel([$chave]);
    }

    /**
     * Os alvos que ainda existem na carteira da conta, com documento válido — mesmo corte do
     * "Consultar novamente" ({@see ReconsultaPelaTela::oferta}).
     *
     * @param  list<string>  $refs  "tipo:id"
     * @return list<array{tipo: string, id: int, nome: string, documento: string, tipo_pessoa: string}>
     */
    private function alvosDaCarteira(array $refs, int $userId): array
    {
        $porTipo = ['participante' => [], 'cliente' => []];
        foreach ($refs as $ref) {
            [$tipo, $id] = explode(':', $ref, 2) + [1 => 0];
            if (isset($porTipo[$tipo]) && (int) $id > 0) {
                $porTipo[$tipo][] = (int) $id;
            }
        }

        $alvos = [];
        foreach (['cliente' => Cliente::query(), 'participante' => Participante::query()] as $tipo => $query) {
            if ($porTipo[$tipo] === []) {
                continue;
            }
            foreach ($query->where('user_id', $userId)->whereIn('id', $porTipo[$tipo])
                ->whereRaw(Documento::sqlEhDocumento('documento'))->orderBy('id')->get() as $registro) {
                $documento = (string) Documento::normalizar((string) $registro->documento);
                $alvos[] = [
                    'tipo' => $tipo,
                    'id' => (int) $registro->id,
                    'nome' => trim((string) ($registro->razao_social ?: ($registro->nome ?? ''))),
                    'documento' => $documento,
                    'tipo_pessoa' => strlen($documento) === 11 ? 'PF' : 'PJ',
                ];
            }
        }

        return $alvos;
    }

    /**
     * Chama o método da tela de Consultas com a identidade e a sessão da requisição real — a mesma
     * ponte da `CestaConsulta::chamarTela`. O `Referer` viaja junto: é dele que o lote tira a origem.
     *
     * @return array{0: int, 1: array<string, mixed>}
     */
    private function chamarTela(Request $origem, string $metodo, array $payload): array
    {
        $sub = Request::create($origem->getSchemeAndHttpHost().'/app/consulta/nova/fontes', 'POST', $payload);
        $sub->headers->set('Accept', 'application/json');
        $sub->headers->set('referer', (string) $origem->headers->get('referer', url('/app/consultas')));
        $sub->server->set('REMOTE_ADDR', $origem->ip());
        $sub->setUserResolver($origem->getUserResolver());
        if ($origem->hasSession()) {
            $sub->setLaravelSession($origem->session());
        }
        $sub->attributes->add($origem->attributes->all());
        try {
            $resposta = app(ConsultaController::class)->{$metodo}($sub);
        } catch (ValidationException $e) {
            return [422, ['success' => false, 'error' => (string) collect($e->errors())->flatten()->first()]];
        } catch (HttpException $e) {
            return [$e->getStatusCode(), ['success' => false, 'error' => $e->getMessage() ?: 'Pedido recusado.']];
        }

        return [$resposta->getStatusCode(), (array) $resposta->getData(true)];
    }
}
