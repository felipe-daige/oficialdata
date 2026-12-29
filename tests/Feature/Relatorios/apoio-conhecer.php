<?php

/** Pedido fictício do Conhecer, usado pelos testes do resultado e do PDF. */

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\RelatorioPedido;
use App\Models\User;

const CRE_FONTES = [
    'PJ' => ['pgfn_devedores', 'cadin_nacional', 'cndt', 'ceis', 'cnep', 'cepim', 'leniencia', 'improbidade', 'tcu_cnp',
        'tcu_cni_inidoneo', 'tcu_contas_irregulares', 'sit_trabalho_escravo', 'ofac_sancoes', 'onu_sancoes', 'icij_offshore_leaks'],
    'PF' => ['pgfn_devedores', 'cadin_nacional', 'cndt', 'ceis', 'cnep', 'improbidade', 'ceaf', 'tcu_cnp', 'tcu_cni_inidoneo',
        'tcu_cni_inabilitado', 'tcu_contas_irregulares', 'sit_trabalho_escravo', 'ofac_sancoes', 'onu_sancoes', 'icij_offshore_leaks'],
];

/** Tudo consultado e limpo; `$dados` e `$comp` trocam o que o teste precisa (`null` tira a fonte). */
function crePedido(string $tipo = 'PJ', array $dados = [], array $comp = [], array $ident = []): RelatorioPedido
{
    $processos = ['tjsp_esaj_primeiro_grau', 'trf3_pje_primeiro_grau'];
    $limpo = ['status' => 'Negativa', 'nada_consta' => true];
    $base = array_fill_keys([...CRE_FONTES[$tipo], ...$processos], $limpo);
    $base['_fontes_meta'] = array_map(fn () => ['status' => 'sucesso', 'em' => '2026-12-29T13:00:00+00:00'], $base);
    $base += $tipo === 'PJ'
        ? ['razao_social' => 'ALFA COMERCIO LTDA', 'situacao_cadastral' => 'ATIVA', 'data_inicio_atividade' => now()->subYears(10)->subDay()->format('Y-m-d'),
            'cnaes' => [['codigo' => 1, 'descricao' => 'Comércio de móveis', 'principal' => true]], 'endereco' => ['uf' => 'SP', 'municipio' => 'SAO PAULO'],
            'qsa' => [['nome' => 'MARIA SOUZA', 'cpf_cnpj' => '529.982.247-25', 'qualificacao' => 'Sócio-Administrador', 'data_entrada' => '2016-03-01', 'tipo' => 'PF']]]
        : ['investigativa_cpf' => ['status' => 'Positiva', 'nome' => 'FULANO DE TAL'], 'cadastro_pf' => ['nome' => 'FULANO DE TAL', 'status' => 'REGULAR', 'situacao_cadastral' => 'REGULAR'],
            'participacao_societaria' => $limpo];
    foreach ($dados as $chave => $bloco) {
        $base[$chave] = str_starts_with($chave, '_') ? array_replace($base[$chave] ?? [], $bloco) : $bloco;
    }
    $base = array_filter($base, fn ($b) => $b !== null);

    $locais = $tipo === 'PJ' ? ['ue_sancoes', 'uk_sancoes'] : ['pep_cgu', 'ue_sancoes', 'uk_sancoes'];
    $composicao = ['opcoes' => ['modelo' => 'conhecer', 'relacao' => 'cliente', 'credito' => false], 'preco' => ['total' => 39, 'bruto' => 39],
        'principal' => ['SP' => CRE_FONTES[$tipo]], 'processos' => ['SP' => $processos], 'indisponiveis' => [],
        'listas' => array_fill_keys($locais, $limpo + ['versao' => '2026-12-28']), 'listas_versoes' => ['pep' => '2026-11', 'ofac' => '2026-12-20']];
    if ($tipo === 'PJ') {
        $composicao += ['listas_socios' => ['achados' => [], 'sem_resposta' => [], 'nao_procurados' => []],
            'cadeia' => ['pessoas' => [['nome' => 'MARIA SOUZA', 'tipo' => 'PF', 'mascara' => '***.982.247-**', 'qualificacao' => 'Sócio-Administrador',
                'entrada' => '2016-03-01', 'caminho' => ['ALFA COMERCIO LTDA'], 'nivel' => 1]], 'empresas' => [], 'completa' => true, 'motivo' => null,
                'cortada' => false, 'consultado_em' => '2026-12-29T13:05:00+00:00']];
    }

    $user = User::factory()->create(['is_admin' => true]);
    $pedido = RelatorioPedido::create(['user_id' => $user->id, 'documento' => $tipo === 'PJ' ? '00000000000191' : '11144477735', 'tipo_pessoa' => $tipo,
        'tipo' => 'essencial', 'ufs' => ['SP'], 'finalidade' => 'Análise.', 'status' => 'pronto', 'etapa' => 'montagem', 'preco_cobrado' => 39,
        'dados_identificacao' => $ident + ($tipo === 'PJ' ? ['nome' => 'ALFA COMERCIO LTDA', 'situacao' => 'ATIVA', 'uf' => 'SP',
            'data_inicio_atividade' => $base['data_inicio_atividade'] ?? null]
            : ['nome' => 'FULANO DE TAL', 'situacao' => 'REGULAR', 'uf' => 'SP', 'nascimento_iso' => '1980-08-07', 'nascimento_confirmado' => true, 'falecido' => false]),
        'composicao' => array_replace($composicao, $comp)]);
    $lote = ConsultaLote::create(['user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => 1, 'creditos_cobrados' => 0,
        'origem' => ConsultaLote::ORIGEM_RELATORIO, 'fontes_selecionadas' => []]);
    ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'resultado_dados' => $base, 'status' => 'sucesso', 'consultado_em' => now()]);
    $pedido->update(['lotes' => ['principal' => [$lote->id]]]);

    return $pedido->fresh();
}
