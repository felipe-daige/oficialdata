<?php

use App\Models\BemEncontrado;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Investigacao;
use App\Models\MatriculaLeitura;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Support\Bem;
use Dompdf\Dompdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/*
 * Um caso de cobrança fictício do Estúdio: a devedora, a empresa dela e o marido; 12 consultas, os
 * comprovantes de até 10 delas e a doação de um imóvel 100 dias depois da execução. Nenhuma
 * consulta, robô ou IA de verdade: só linhas no banco de teste e PDFs feitos aqui.
 */
return static function (User $user, int $comprovantes = 10, bool $transferencia = true): Investigacao {
    $raiz = '12345678909';
    $empresa = '45987321000160';
    $marido = '98765432100';
    $caso = Investigacao::create([
        'user_id' => $user->id, 'nome' => 'Cobrança Marina Teles', 'alvo_documento' => $raiz, 'alvo_nome' => 'MARINA ALBUQUERQUE TELES',
        'finalidade_lgpd' => 'Cobrança de Dívida: execução do contrato de locação', 'grafo' => ['nos' => []],
    ]);
    foreach ([[$raiz, 'MARINA ALBUQUERQUE TELES', 'Alvo', true], [$empresa, 'REDE PRADO SUPERMERCADOS S.A.', 'Descoberta', false], [$marido, 'JOÃO TELES', 'Descoberta', false]] as $i => [$doc, $nome, $papel, $ehRaiz]) {
        $pessoa = DB::table('pessoas')->insertGetId(['user_id' => $user->id, 'documento' => $doc, 'nome' => $nome]);
        DB::table('investigacao_pessoa')->insert(['user_id' => $user->id, 'investigacao_id' => $caso->id, 'pessoa_id' => $pessoa, 'raiz' => $ehRaiz, 'created_at' => now()->addSeconds($i)]);
        DB::table('pessoa_origens')->insert(['user_id' => $user->id, 'pessoa_id' => $pessoa, 'investigacao_id' => $caso->id, 'tipo' => 'consulta',
            'referencia' => (string) $i, 'fonte' => 'cadastro', 'papel' => $papel, 'evento' => hash('sha256', 'origem'.$caso->id.$i)]);
    }
    foreach ([['pj_'.$empresa, 'socio', ['rotulo' => 'sócia administradora', 'fontes' => ['cadastro'], 'desde' => '2019-05-02', 'confianca' => Bem::CONFIANCA_REGISTRO_OFICIAL]],
        ['pf_'.$marido, 'conjuge', ['rotulo' => 'cônjuge', 'fontes' => ['investigativa_cpf'], 'confianca' => Bem::CONFIANCA_INDICIO]]] as $i => [$para, $tipo, $evidencia]) {
        DB::table('investigacao_relacoes')->insert(['user_id' => $user->id, 'investigacao_id' => $caso->id, 'evento' => hash('sha256', 'rel'.$caso->id.$i),
            'de' => 'pf_'.$raiz, 'para' => $para, 'tipo' => $tipo, 'natureza' => 'origem', 'evidencia' => json_encode($evidencia)]);
    }

    $consultas = [
        [$raiz, 'cadastro_quod', ['registros' => [['tipo' => 'Endereço', 'contato' => 'Rua das Acácias, 120, Cambuí, Campinas - SP', 'visto_em' => '05/11/2026']]]],
        [$raiz, 'pesquisa_previa_bens', ['ufs_pesquisadas' => ['SP'], 'ocorrencia' => true, 'imoveis' => [
            ['matricula' => '48.213', 'cartorio' => '2º Registro de Imóveis de Campinas', 'cidade' => 'Campinas', 'uf' => 'SP'],
            ['matricula' => '51.904', 'cartorio' => '1º Registro de Imóveis de Campinas', 'cidade' => 'Campinas', 'uf' => 'SP'],
        ]]],
        [$raiz, 'historico_veicular', ['veiculos' => [['placa' => 'FTR4E21', 'marca_modelo' => 'VW/T-CROSS', 'valor_fipe' => 98500, 'restricoes' => 'Alienação Fiduciária']]]],
        [$raiz, 'pgfn_devedores', ['registros' => [
            ['inscricao' => '80 6 25 004512-07', 'natureza' => 'Não Previdenciária', 'situacao' => 'Ajuizada', 'inscrita_em' => '2025-03-14', 'valor' => 48217.33],
            ['inscricao' => '80 1 24 011873-40', 'natureza' => 'Previdenciária', 'situacao' => 'Em Cobrança', 'inscrita_em' => '2024-09-02', 'valor' => 12904.10],
        ]]],
        [$raiz, 'protestos', ['registros' => [['data_protesto' => '2025-08-19', 'valor_protestado' => 7340.00, 'cartorio' => '1º Tabelião de Protesto de Campinas']]]],
        [$raiz, 'processos', ['registros' => [
            ['processo' => '1002345-67.2026.8.26.0114', 'classe' => 'EXECUÇÃO DE TÍTULO EXTRAJUDICIAL', 'tribunal' => 'TJSP', 'polo' => 'Executada', 'situacao' => 'Ativo', 'distribuicao' => '2026-01-02'],
            ['processo' => '0004567-11.2024.5.15.0001', 'classe' => 'AÇÃO TRABALHISTA', 'tribunal' => 'TRT15', 'polo' => 'Passivo', 'situacao' => 'Arquivado', 'distribuicao' => '2024-06-10'],
        ]]],
        [$raiz, 'participacao_societaria', ['participacoes' => [['razao_social' => 'REDE PRADO SUPERMERCADOS S.A.', 'cnpj' => $empresa, 'data_entrada' => '2019-05-02']]]],
        [$raiz, 'credito_score_pf', ['score' => 312, 'score_faixa' => 'Baixo']],
        [$raiz, 'renda_presumida', ['renda_presumida' => '4.850,00']],
        [$raiz, 'registradores_matricula', ['status' => 'sucesso', 'matricula' => '48.213']],
        [$empresa, 'cadastro', ['razao_social' => 'REDE PRADO SUPERMERCADOS S.A.', 'situacao_cadastral' => 'ATIVA', 'data_inicio_atividade' => '2015-03-10', 'qsa' => [['nome' => 'MARINA ALBUQUERQUE TELES']]]],
        [$marido, 'investigativa_cpf', ['enderecos' => [['endereco' => 'Rua das Acácias, 120, Campinas, SP']]]],
    ];
    // Um PDF só, com um comentário diferente no fim de cada cópia: SHA-256 próprio sem renderizar 40 vezes.
    $dom = new Dompdf;
    $dom->loadHtml('<p style="font-family: sans-serif">Comprovante fictício da consulta</p>');
    $dom->render();
    $base = $dom->output();
    $pdf = static fn (string $titulo): string => $base."\n%".$titulo."\n";
    $lote = ConsultaLote::create(['user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => 3]);
    $anexados = 0;
    $matricula = null;
    foreach ($consultas as $i => [$doc, $fonte, $bloco]) {
        if ($fonte !== 'registradores_matricula' && $fonte !== 'renda_presumida' && $anexados < $comprovantes) {
            $path = "comprovantes/{$user->id}/{$fonte}-{$doc}-{$i}.pdf";
            Storage::disk('local')->put($path, $pdf($fonte.' '.$doc));
            $bloco['comprovante_arquivo'] = $path;
            $anexados++;
        }
        $resultado = ConsultaResultado::create([
            'consulta_lote_id' => $lote->id, 'user_id' => $user->id, 'alvo_documento' => $doc, 'status' => 'concluido',
            'consultado_em' => now()->subMinutes(60 - $i),
            'resultado_dados' => $fonte === 'cadastro' ? $bloco : [$fonte => $bloco],
        ]);
        $matricula = $fonte === 'registradores_matricula' ? $resultado : $matricula;
    }
    // Comprovantes além dos 10 do pior caso, para o teto: um por consulta extra da devedora.
    for ($i = $anexados; $i < $comprovantes; $i++) {
        $path = "comprovantes/{$user->id}/extra-{$i}.pdf";
        Storage::disk('local')->put($path, $pdf('extra '.$i));
        ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'user_id' => $user->id, 'alvo_documento' => $raiz, 'status' => 'concluido',
            'consultado_em' => now()->subDays($i), 'resultado_dados' => ['cnd_extra_'.$i => ['situacao' => 'negativa', 'nada_consta' => true, 'comprovante_arquivo' => $path]]]);
    }

    foreach ([['48.213', $raiz, Bem::VINCULO_PROPRIETARIO, Bem::TIPO_IMOVEL_MATRICULADO], ['51.904', $raiz, Bem::VINCULO_PROPRIETARIO, Bem::TIPO_IMOVEL_MATRICULADO],
        ['FTR4E21', $raiz, Bem::VINCULO_PROPRIETARIO, Bem::TIPO_VEICULO], ['12.880', $empresa, Bem::VINCULO_PROPRIETARIO, Bem::TIPO_IMOVEL_MATRICULADO],
        ['45987321000160', $raiz, Bem::VINCULO_SOCIO, Bem::TIPO_EMPRESA]] as [$id, $doc, $vinculo, $tipo]) {
        BemEncontrado::create(['user_id' => $user->id, 'alvo_tipo' => 'participante', 'alvo_documento' => $doc, 'tipo' => $tipo, 'identificador' => $id,
            'vinculo' => $vinculo, 'confianca' => $tipo === Bem::TIPO_VEICULO ? Bem::CONFIANCA_INDICIO : Bem::CONFIANCA_REGISTRO_OFICIAL,
            'descricao' => $tipo === Bem::TIPO_VEICULO ? 'VW/T-CROSS 2022' : 'Apartamento', 'uf' => 'SP', 'municipio' => 'CAMPINAS',
            'fonte' => $tipo === Bem::TIPO_VEICULO ? 'historico_veicular' : 'pesquisa_previa_bens', 'consultado_em' => now(),
            'detalhes' => $tipo === Bem::TIPO_VEICULO ? ['restricoes' => 'Alienação Fiduciária'] : ['cartorio' => '2º RI de Campinas']]);
    }
    if ($transferencia) {
        MatriculaLeitura::create([
            'account_id' => app(AccountService::class)->ensureForOwner($user)->account_id, 'user_id' => $user->id, 'consulta_resultado_id' => $matricula->id,
            'arquivo_path' => 'x.pdf', 'arquivo_sha256' => str_repeat('d', 64), 'status' => MatriculaLeitura::STATUS_CONCLUIDA, 'origem' => 'resultado',
            'leitura' => ['imovel' => ['matricula' => '48.213', 'cartorio' => '2º Registro de Imóveis de Campinas'], 'proprietarios_atuais' => [], 'onus_vigentes' => [],
                'cadeia' => [['ato' => 'R.3', 'data' => '12/04/2026', 'forma' => 'doacao', 'valor' => null,
                    'transmitentes' => [['nome' => 'MARINA ALBUQUERQUE TELES', 'documento' => '123.456.789-09']],
                    'adquirentes' => [['nome' => 'JOÃO TELES', 'documento' => '987.654.321-00']]]]],
        ]);
    }

    return $caso;
};
