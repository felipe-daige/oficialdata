<?php

namespace App\Services\Relatorios;

use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Aplicabilidade\AplicabilidadeMatriz;
use App\Services\Consultas\Aplicabilidade\Modo;
use App\Services\Monitoramento\ComposicaoVarreduraJudicial;
use App\Support\Monitoramento\TribunalCnj;
use App\Support\NomeFonte;

/** Composição única para mapa, orçamento e execução; não faz consultas externas. */
class DossieJudicial
{
    public const CLASSES = [
        'certidoes' => ['nome' => 'Certidões', 'servico' => 9.90, 'descricao' => 'Certidões disponíveis e documentos oficiais, com seus limites.'],
        'varredura' => ['nome' => 'Varredura processual', 'servico' => 19.90, 'descricao' => 'Descoberta por documento e processos únicos, com origem e situação.'],
        'aprofundado' => ['nome' => 'Dossiê aprofundado', 'servico' => 29.90, 'descricao' => 'Certidões e varredura independentes, reunidas com o detalhamento disponível.'],
    ];

    public const ESFERAS = ['estadual' => 'Estadual', 'federal' => 'Federal', 'trabalhista' => 'Trabalhista', 'superiores' => 'Tribunais superiores'];

    public function __construct(private ComposicaoVarreduraJudicial $varredura, private CatalogoFontesAvulsas $catalogo,
        private AplicabilidadeMatriz $matriz) {}

    public function catalogo(string $pessoa, int $owner): array
    {
        $fontes = [];
        foreach ($this->varredura->paraPessoa($pessoa, $owner)['cobertura'] as $fonte) {
            $ufs = [];
            foreach ($fonte['tribunais'] as $tribunal) {
                $ufs = array_merge($ufs, TribunalCnj::ufs($tribunal));
            }
            // Não inventar alcance territorial de segmento ainda não mapeado.
            if ($ufs === []) {
                continue;
            }
            $fontes[] = $fonte + ['tipo' => 'processos', 'ufs' => array_values(array_unique($ufs)),
                'esfera' => str_starts_with($fonte['tribunais'][0], '4.') ? 'federal' : 'estadual'];
        }
        $disponiveis = $this->catalogo->chavesDisponiveis($pessoa, $owner);
        // Certidão estadual: a composição dos cinco relatórios (`tj.*.certidoes`) mais o bloco próprio
        // do dossiê (`certidoes_dossie`), que existe para não mexer no preço daqueles cinco.
        //
        // 🔴 Quem atende CPF ou CNPJ é o CATÁLOGO, nunca a natureza do mapa. Usar `criminal`/`falencia`
        // como gate de pessoa escondia certidão que a avulsa vende: criminal de CNPJ em sete UFs e
        // falência de CPF em cinco, medidas em 02/11/2026. A natureza segue sendo rótulo de
        // composição dos relatórios, e por isso `certidoes_dossie` não tem natureza nenhuma.
        $porUf = [];
        foreach ((array) config('relatorios.tj', []) as $uf => $config) {
            $porUf[$uf] = array_merge([], ...array_values(array_map('array_values', (array) ($config['certidoes'] ?? []))));
        }
        foreach ((array) config('relatorios.certidoes_dossie', []) as $uf => $chaves) {
            $porUf[$uf] = array_merge($porUf[$uf] ?? [], (array) $chaves);
        }
        foreach ($porUf as $uf => $chaves) {
            foreach (array_intersect($chaves, $disponiveis) as $chave) {
                $fontes[] = ['chave' => $chave, 'tipo' => 'certidoes', 'ufs' => [$uf], 'esfera' => 'estadual',
                    // Limite por CHAVE antes do limite por UF: o bloco do dossiê carrega fonte que não é
                    // certidão de tribunal (relação do MP estadual), e o texto por UF seria falso nela.
                    'limite' => config('relatorios.limites_dossie_por_chave.'.$chave)
                        ?? config('relatorios.observacoes_tj.'.$uf)
                        ?? 'Certidão do tribunal estadual. Modelo, sistemas e prazo próprios; não comprova ausência em outros acervos.'];
            }
        }
        // Certidão federal emitida por REGIÃO: uma emissão vale para as UFs da região, e `compor()`
        // cobra a chave uma vez só. Esta lista existe para pintar o mapa e declarar a esfera.
        foreach ((array) config('relatorios.certidoes_dossie_regionais', []) as $chave => $spec) {
            if (in_array($chave, $disponiveis, true)) {
                $fontes[] = ['chave' => $chave, 'tipo' => 'certidoes', 'ufs' => array_values((array) $spec['ufs']),
                    'esfera' => (string) $spec['esfera'],
                    'limite' => 'Certidão da Justiça Federal emitida por região: uma emissão cobre as UFs daquela região e não alcança as demais.'];
            }
        }
        foreach (['certidao_trf' => ['federal', 'Certidão cível CJF: regiões efetivamente emitidas; TRF6 não está automaticamente incluído.'],
            'certidao_trf_criminal' => ['federal', 'Certidão criminal CJF: regiões efetivamente emitidas; não cobre execução penal estadual.'],
            'certidao_trf_eleitoral' => ['federal', 'Certidão eleitoral CJF: regiões efetivamente emitidas; não substitui a certidão da Justiça Eleitoral.'],
            'certidao_mpf' => ['federal', 'Certidão do Ministério Público Federal; procedimentos sigilosos e inquéritos não aparecem.'],
            'certidao_mpt' => ['trabalhista', 'Certidão do Ministério Público do Trabalho: emitida pela PRT da UF escolhida, não é relatório nacional.'],
            'certidao_stj' => ['superiores', 'Certidão do STJ; não é pesquisa em todos os tribunais.'],
            'cndt' => ['trabalhista', 'CNDT: débitos trabalhistas no BNDT; não é relação de todos os processos trabalhistas.']] as $chave => [$esfera, $limite]) {
            if (in_array($chave, $disponiveis, true)) {
                $fontes[] = ['chave' => $chave, 'tipo' => 'certidoes', 'ufs' => [], 'esfera' => $esfera, 'limite' => $limite];
            }
        }

        return array_values(collect($fontes)->unique('chave')->map(fn ($f) => $f + ['nome' => NomeFonte::de($f['chave'])])->all());
    }

    public function compor(User $owner, array $dados): array
    {
        $pessoa = strlen($dados['documento']) === 11 ? 'PF' : 'PJ';
        $classe = $dados['classe'];
        $ufs = $dados['ufs'];
        $lotes = [];
        $entradas = [];
        $excluidas = [];
        foreach ($this->catalogo($pessoa, $owner->id) as $fonte) {
            if (! in_array($fonte['esfera'], $dados['esferas'], true)
                || ($fonte['ufs'] !== [] && ! array_intersect($ufs, $fonte['ufs']))
                || ($classe === 'certidoes' && $fonte['tipo'] !== 'certidoes')
                || ($classe === 'varredura' && $fonte['tipo'] !== 'processos')
                || in_array($fonte['chave'], $dados['excluir'] ?? [], true)) {
                continue;
            }
            // Uma chamada por fonte. Fontes regionais não se multiplicam pelo número de UFs.
            $uf = $fonte['ufs'] === [] ? 'BR' : array_values(array_intersect($ufs, $fonte['ufs']))[0];
            $alvo = $this->alvo($dados, $pessoa, $uf === 'BR' ? $ufs[0] : $uf);
            $matriz = $this->matriz->montar([$fonte['chave']], [$alvo], Modo::OFERTA);
            if ($motivo = $matriz->exclusoesDe($alvo)[$fonte['chave']] ?? null) {
                $excluidas[] = $fonte + $motivo;

                continue;
            }
            $fonte['preco'] = round($this->catalogo->precoDe($fonte['chave'], $alvo, $owner->id), 2);
            $fonte['uf_lote'] = $uf;
            $entradas[] = $fonte;
            $lotes[$fonte['tipo'].':'.$uf][] = $fonte['chave'];
        }
        $cota = [];
        if (\App\Support\Consultas\BuscaProcessual::ativa() && $entradas !== []) {
            [$entradas, $cota] = $this->comoNoCatalogo($owner, $entradas, $this->alvo($dados, $pessoa, $ufs[0]));
        }
        $fontes = round(array_sum(array_column($entradas, 'preco')), 2);
        $servico = self::servico($classe);

        return ['classe' => $classe, 'nome' => self::CLASSES[$classe]['nome'], 'tipo_pessoa' => $pessoa,
            'ufs' => $ufs, 'esferas' => $dados['esferas'], 'fontes' => $entradas, 'excluidas' => $excluidas,
            'lotes' => $lotes, 'cota' => $cota, 'preco' => ['servico' => $servico, 'fontes' => $fontes,
                'total' => round($servico + $fontes, 2)],
            'regra' => \App\Support\Consultas\BuscaProcessual::ativa()
                ? 'Fontes pelas condições da conta, com a cota do plano. Consulta inicial de cada fonte, com os limites descritos; páginas extras e monitoramento não incluídos. Fontes sem entrega têm seu preço devolvido.'
                : 'Serviço do dossiê + fontes pelas condições da conta, sem consumo da cota de consultas avulsas. Consulta inicial de cada fonte, com os limites descritos; páginas extras e monitoramento não incluídos. Fontes sem entrega têm seu preço devolvido; o serviço de montagem permanece cobrado quando o PDF é entregue.'];
    }

    /**
     * Taxa de montagem da classe. Com o preço único (10/11/2026) não há taxa: a busca de
     * `/app/processos` já entrega PDF de graça, e a taxa deixava o relatório pior que ela.
     */
    public static function servico(string $classe): float
    {
        return \App\Support\Consultas\BuscaProcessual::ativa() ? 0.0 : (float) self::CLASSES[$classe]['servico'];
    }

    /**
     * Preço do relatório = preço do catálogo para as mesmas fontes, com a cota do plano: mesma
     * `precificar()` (piso por busca) e mesma `aplicarFranquia()` (1 da cota a cada 5 tribunais).
     *
     * @param  list<array<string, mixed>>  $entradas
     * @return array{0: list<array<string, mixed>>, 1: list<string>} entradas com preço e fontes cobertas pela cota
     */
    private function comoNoCatalogo(User $owner, array $entradas, array $alvo): array
    {
        $preco = $this->catalogo->precificar(array_column($entradas, 'chave'), (int) $owner->id, $alvo);
        $cotado = app(\App\Services\Consultas\ExecutarLoteAvulsoService::class)->aplicarFranquia($owner, [self::ALVO_COTA => $preco]);
        $precos = $cotado['precos_por_alvo'][self::ALVO_COTA]['precos'] ?? $preco['precos'];
        foreach ($entradas as $i => $entrada) {
            $entradas[$i]['preco'] = round((float) ($precos[$entrada['chave']] ?? $entrada['preco']), 2);
        }

        return [$entradas, array_values(array_map(fn (array $c) => $c['fonte'], $cotado['cobertas']))];
    }

    /** Rótulo do alvo na alocação da cota do orçamento; a reserva usa `relatorio:{id}`. */
    private const ALVO_COTA = 'relatorio';

    public function alvo(array $dados, string $pessoa, string $uf): array
    {
        return ['tipo' => 'cliente', 'id' => 0, 'tipo_pessoa' => $pessoa, 'documento' => $dados['documento'],
            'cpf' => $pessoa === 'PF' ? $dados['documento'] : null, 'cnpj' => $pessoa === 'PJ' ? $dados['documento'] : null,
            'uf' => $uf, 'nome' => $dados['nome'], 'razao_social' => $pessoa === 'PJ' ? $dados['nome'] : null,
            'birthdate' => $dados['nascimento_iso'] ?? '', ...array_intersect_key($dados, array_flip(['nome_mae', 'nome_pai', 'rg', 'rg_digito', 'cin_expedicao', 'genero', 'municipio']))];
    }

    public static function tipo(string $classe): string
    {
        return 'judicial_'.$classe;
    }

    public static function ehJudicial(RelatorioPedido $pedido): bool
    {
        return in_array($pedido->tipo, array_map(self::tipo(...), array_keys(self::CLASSES)), true);
    }
}
