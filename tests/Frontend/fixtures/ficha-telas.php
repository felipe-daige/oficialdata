<?php

/*
 * As telas do pedido da Ficha, com dados inventados, para conferir o desenho no navegador (claro, escuro, celular):
 *   scripts/agente/container php tests/Frontend/fixtures/ficha-telas.php > telas.json
 * Sai um JSON {caso: {html, andamento}}. Não grava nada: os pedidos existem só na memória.
 */
require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (! str_starts_with((string) config('database.connections.pgsql.database'), 'oficialdata_test')) {
    throw new RuntimeException('Exige banco isolado');
}
config()->set('app.ficha_url', 'https://fichadoimovel.com.br');
config()->set('app.ficha_compra', true);
config()->set('app.ficha_endereco_recente', 'todos');

use App\Models\FichaPedido;
use App\Support\Ficha\AreaFicha;
use App\Support\Ficha\PedidoTela;
use Illuminate\Support\Facades\Auth;

// A conta existe só dentro desta transação, que é desfeita no fim.
Illuminate\Support\Facades\DB::beginTransaction();
register_shutdown_function(fn () => Illuminate\Support\Facades\DB::rollBack());
$conta = App\Models\User::factory()->create(['name' => 'Marina', 'sobrenome' => 'Prado', 'email' => 'marina@exemplo.com.br']);
// Liberada para localizar pessoas: é a conta que vê todas as consultas.
app(App\Services\Accounts\AccountService::class)->ensureForOwner($conta);
$conta->ownedAccount()->first()->forceFill(['fontes_sensiveis_liberadas' => array_fill_keys(App\Services\Ficha\AdminClientesFicha::LOCALIZACAO, ['em' => now()->toIso8601String(), 'por' => 1])])->save();
$imovel = ['matricula' => '45.812', 'municipio' => 'Campinas', 'uf' => 'SP', 'cartorio' => '2'];
$fonte = fn (string $rotulo, string $grupo, string $situacao, string $texto = '') => ['chave' => 'x', 'rotulo' => $rotulo, 'grupo' => $grupo, 'tema' => App\Services\Relatorios\LeitorResultados::temaDe($grupo), 'situacao' => $situacao, 'status_texto' => $texto];
$fontes = [$fonte('TJSP / e-SAJ: Processos do 1º grau (São Paulo)', 'processos', 'positiva', '1 processo'), $fonte('Protestos (Cenprot Nacional)', 'protesto', 'negativa', 'Nada consta'), $fonte('CNDT: Débitos trabalhistas', 'trabalhista', 'negativa', 'Negativa'),
    $fonte('Certidão cível do TJSP', 'tj_civel', 'nao_respondeu', 'Sem resposta'), $fonte('PGFN: Dívida ativa da União', 'divida', 'negativa', 'Nada consta')];
$pessoa = fn (string $nome, string $papel, array $mais = []) => $mais + ['nome' => $nome, 'papel' => $papel, 'consultada' => true, 'fontes' => $fontes, 'processos' => [['tribunal' => 'TJSP / e-SAJ', 'numero' => '10123456720258260114', 'classe' => 'Execução de Título Extrajudicial', 'distribuicao' => '12/03/2025', 'valor' => 'R$ 39.870,00']], 'protestos' => []];
$laudo = fn (bool $anunciar) => [
    'sinal' => $anunciar ? ['cor' => 'verde', 'rotulo' => 'Sem apontamentos', 'titulo' => 'Nada encontrado nas bases consultadas.', 'frase' => 'Não achamos impedimento nas bases consultadas nem na leitura da matrícula. Confira a lista antes de anunciar.']
        : ['cor' => 'amarelo', 'rotulo' => 'Atenção', 'titulo' => '2 pontos para resolver antes de assinar.', 'frase' => 'Veja abaixo o que pedir em cada um. Há mais 1 para confirmar.'],
    'perguntas' => array_values(array_filter([
        ['icone' => 'perfil', 'pergunta' => $anunciar ? 'O dono confere com a matrícula?' : 'Quem vende é o dono?', 'cor' => 'verde', 'resposta' => 'Sim, confere'],
        ['icone' => 'documento', 'pergunta' => 'A matrícula tem penhora ou dívida?', 'cor' => $anunciar ? 'verde' : 'consta', 'resposta' => $anunciar ? 'Nada encontrado' : 'Alienação fiduciária'],
        ['icone' => 'balanca', 'pergunta' => $anunciar ? 'O dono tem dívidas ou processos?' : 'Quem vende tem dívidas ou processos?', 'cor' => $anunciar ? 'verde' : 'consta', 'resposta' => $anunciar ? 'Nada consta' : 'Sim, 1 processo'],
        $anunciar ? null : ['icone' => 'historico', 'pergunta' => 'Os donos anteriores têm processos?', 'cor' => 'verde', 'resposta' => 'Nada consta'],
        ['icone' => 'predio', 'pergunta' => 'O IPTU está em dia?', 'cor' => 'verde', 'resposta' => 'Sim, sem débitos'],
        ['icone' => 'lupa-lista', 'pergunta' => 'Todas as consultas responderam?', 'cor' => $anunciar ? 'verde' : 'cinza', 'resposta' => $anunciar ? 'Sim' : 'Não, 1 sem resposta'],
    ])),
    'pontos' => $anunciar ? [] : [
        ['cor' => 'consta', 'titulo' => 'Alienação fiduciária na matrícula', 'detalhe' => ['Banco Exemplo S.A.', 'R$ 212.000,00 · Ato R.6'], 'significa' => 'O imóvel está financiado. Enquanto a dívida existir, ele garante o banco.', 'fazer' => 'Peça o saldo devedor e combine a quitação na escritura.', 'icone' => 'cadeado'],
        ['cor' => 'consta', 'titulo' => 'Processo contra quem vende', 'detalhe' => ['Helena C. Duarte', 'TJSP: 1 processo'], 'significa' => 'Alguém cobra essa pessoa na Justiça. Se ela vender e ficar sem bens, a venda pode ser questionada.', 'fazer' => 'Peça a certidão do processo e mostre a um advogado.', 'icone' => 'balanca'],
        ['cor' => 'cinza', 'titulo' => '1 consulta não respondeu', 'detalhe' => ['Helena C. Duarte: Certidão cível do TJSP'], 'significa' => 'O órgão não deu resultado. Não quer dizer que está tudo certo.', 'fazer' => 'Peça essas certidões ao vendedor ou consulte de novo mais tarde.', 'icone' => 'relogio'],
    ],
    'lista' => array_map(App\Support\Reports\LaudoImovel::itemDaLista(...), $anunciar ? App\Services\Relatorios\MontarRelatorioImovel::CHECKLIST_ANUNCIAR : App\Services\Relatorios\MontarRelatorioImovel::CHECKLIST),
    'imovel' => ['matricula' => '45.812', 'cartorio' => '2º Registro de Imóveis de Campinas', 'endereco' => 'Rua das Palmeiras, 210, Jardim Flores, Campinas/SP', 'descricao' => 'Casa residencial com três dormitórios, sala, cozinha, dois banheiros e garagem, em terreno de 250 m².', 'area' => 'Terreno: 250,00 m²; construída: 142,30 m²'],
];
$leitura = ['estado' => 'concluida', 'imovel' => ['matricula' => '31.207', 'endereco' => 'Rua das Acácias, 480, apto 207, Piracicaba/SP', 'cartorio' => '1º Registro de Imóveis de Piracicaba', 'descricao' => 'Apartamento nº 207 do Bloco C', 'area' => 'Privativa: 48,20 m²'],
    'donos' => [['nome' => 'BANCO EXEMPLO S.A.', 'documento' => '11222333000181', 'fracao' => 'Totalidade', 'estado_civil' => null, 'regime_bens' => null, 'ato' => 'R.7/31.207', 'falecido' => false, 'conjuge' => null]],
    'onus_vigentes' => [['tipo' => 'Ônus', 'credor' => 'BANCO EXEMPLO S.A.', 'valor' => null, 'data' => '04/08/2026', 'ato' => 'R.7/31.207']], 'onus_cancelados' => [['tipo' => 'Alienação fiduciária', 'credor' => 'FUNDO FAR', 'ato' => 'R.2', 'ato_cancelamento' => 'AV.4']],
    'donos_anteriores' => [], 'transmissoes' => 2, 'ressalva' => 'Leitura automática. O documento do cartório é o que vale.',
    'alertas' => [['codigo' => 'consolidacao_fiduciaria', 'nivel' => 'amarelo', 'texto' => 'Propriedade consolidada em nome do credor fiduciário (R.7): o imóvel foi tomado por falta de pagamento. A venda pelo credor segue os leilões da Lei 9.514/97; peça os editais e atas dos leilões.', 'atos' => ['R.7']]],
    'atos' => [
        ['ato' => 'R.1/31.207', 'data' => '17/01/2013', 'tipo' => 'transmissao', 'titulo' => 'Compra e venda', 'valor' => 'R$ 44.900,00', 'de' => ['Fundo Far'], 'para' => ['Joana M. Prado'], 'trecho' => 'R.1: pelo contrato por instrumento particular de venda e compra, o proprietário FUNDO FAR vendeu o imóvel a JOANA M. PRADO, brasileira, solteira, inscrita no (CPF), pelo preço de R$ 44.900,00.'],
        ['ato' => 'R.2/31.207', 'data' => '17/01/2013', 'tipo' => 'onus', 'titulo' => 'Alienação fiduciária', 'onus' => 'alienacao_fiduciaria', 'credor' => 'Fundo Far', 'valor' => 'R$ 44.900,00', 'vigente' => false, 'baixa_ato' => 'AV.4/31.207', 'baixa_em' => '14/11/2024', 'observacao' => null, 'trecho' => 'R.2: ALIENAÇÃO FIDUCIÁRIA. A devedora alienou o imóvel ao FUNDO FAR, em garantia do pagamento da dívida.'],
        ['ato' => 'AV.4/31.207', 'data' => '14/11/2024', 'tipo' => 'baixa', 'titulo' => 'Baixa: alienação fiduciária', 'credor' => 'Fundo Far', 'baixa_de' => 'R.2/31.207', 'valor' => null, 'trecho' => null],
        ['ato' => 'R.5/31.207', 'data' => '14/11/2024', 'tipo' => 'transmissao', 'titulo' => 'Compra e venda', 'valor' => 'R$ 128.000,00', 'de' => ['Joana M. Prado'], 'para' => ['Bruna T. Alves'], 'trecho' => 'R.5: JOANA M. PRADO vendeu o imóvel a BRUNA T. ALVES, brasileira, solteira, pelo preço total de R$ 128.000,00.'],
        ['ato' => 'R.6/31.207', 'data' => '14/11/2024', 'tipo' => 'onus', 'titulo' => 'Alienação fiduciária', 'onus' => 'alienacao_fiduciaria', 'credor' => 'Banco Exemplo S.A.', 'valor' => 'R$ 98.400,00', 'vigente' => false, 'baixa_ato' => 'R.7/31.207', 'baixa_em' => '04/08/2026', 'observacao' => null, 'trecho' => 'R.6: ALIENAÇÃO FIDUCIÁRIA em favor do BANCO EXEMPLO S.A., no valor de R$ 98.400,00, em 420 parcelas mensais.'],
        ['ato' => 'R.7/31.207', 'data' => '04/08/2026', 'tipo' => 'transmissao', 'titulo' => 'Consolidação da propriedade fiduciária', 'valor' => null, 'de' => [], 'para' => ['Banco Exemplo S.A.'], 'trecho' => 'R.7: intimada a devedora e vencido o prazo sem pagamento, consolida-se a propriedade em favor do BANCO EXEMPLO S.A.'],
        ['ato' => 'R.7/31.207', 'data' => '04/08/2026', 'tipo' => 'onus', 'titulo' => 'Restrição', 'onus' => 'outro', 'credor' => 'Banco Exemplo S.A.', 'valor' => null, 'vigente' => true, 'baixa_ato' => null, 'baixa_em' => null, 'observacao' => 'O imóvel só pode ser vendido em leilão público.', 'trecho' => 'Sobre a propriedade consolidada incide a restrição de disponibilidade: só poderá ser alienada em leilão público.'],
    ]];
$siglas = array_merge(array_map(fn ($u) => ['sigla' => $u === 'DF' ? 'TJDFT' : 'TJ'.$u, 'esfera' => 'estadual', 'ufs' => [$u]], array_keys(App\Support\Ficha\CoberturaFicha::GRADE)), array_map(fn ($n) => ['sigla' => 'TRF'.$n, 'esfera' => 'federal', 'ufs' => []], range(1, 6)),
    array_map(fn ($n) => ['sigla' => 'TRT'.$n, 'esfera' => 'trabalhista', 'ufs' => []], range(1, 24)), array_map(fn ($s) => ['sigla' => $s, 'esfera' => 'superior', 'ufs' => []], ['STJ', 'TSE', 'TJMSP', 'TJMMG', 'TJMRS']));
$tribunais = fn (bool $fim) => array_map(fn ($t, $i) => $t + ['grau' => null, 'estado' => $t['sigla'] === 'TJSP' ? 'achou' : ($fim ? ($i === 9 ? 'falhou' : 'nada') : ($i < 24 ? 'nada' : ($i < 27 ? 'agora' : 'fila'))), 'n' => $t['sigla'] === 'TJSP' ? 3 : 0], $siglas, array_keys($siglas));
$processos = [['tribunal' => 'TJSP / e-SAJ', 'numero' => '10123456720258260114', 'classe' => 'Execução de Título Extrajudicial', 'distribuicao' => '12/03/2025', 'valor' => 'R$ 39.870,00'],
    ['tribunal' => 'TJSP / e-SAJ', 'numero' => '10044556620268260114', 'classe' => 'Execução Fiscal', 'distribuicao' => '04/02/2026', 'valor' => 'R$ 8.430,00'], ['tribunal' => 'TJSP / e-SAJ', 'numero' => '10009988720248260650', 'classe' => 'Procedimento Comum Cível', 'distribuicao' => '21/08/2024', 'valor' => null]];
// Resultado de processos (17/12/2026): sem processo com tribunais sem resposta (o pedido 8), empresa com processos e nenhum tribunal respondendo.
$trib = fn (string $sigla, string $esfera, array $ufs, string $estado, int $n = 0) => ['sigla' => $sigla, 'grau' => null, 'esfera' => $esfera, 'ufs' => $ufs, 'estado' => $estado, 'n' => $n];
$falhas = ['AP' => [], 'BA' => [], 'PB' => [], 'RN' => [], 'TO' => [], 'TRF3' => ['MS', 'SP'], 'TRF6' => ['MG'], 'TRT9' => ['PR'], 'TRT12' => ['SC'], 'TRT18' => ['GO']];
$ufsMeta = ['TRF1' => ['DF'], 'TRF2' => ['RJ', 'ES'], 'TRF4' => ['RS', 'PR', 'SC'], 'TRF5' => ['PE'], 'TRT2' => ['SP'], 'TRT15' => ['SP']];
$cinquentaETres = array_merge(
    array_map(fn ($u) => $trib($u === 'DF' ? 'TJDFT' : 'TJ'.$u, 'estadual', [$u], isset($falhas[$u]) ? 'falhou' : 'nada'), ['AC', 'AL', 'AP', 'BA', 'CE', 'DF', 'GO', 'MA', 'MG', 'MS', 'MT', 'PA', 'PB', 'PE', 'PR', 'RJ', 'RN', 'RO', 'RR', 'SC', 'SE', 'SP', 'TO']),
    array_map(fn ($n) => $trib('TRF'.$n, 'federal', $falhas['TRF'.$n] ?? $ufsMeta['TRF'.$n] ?? [], isset($falhas['TRF'.$n]) ? 'falhou' : 'nada'), range(1, 6)),
    array_map(fn ($n) => $trib('TRT'.$n, 'trabalhista', $falhas['TRT'.$n] ?? $ufsMeta['TRT'.$n] ?? [], isset($falhas['TRT'.$n]) ? 'falhou' : 'nada'), range(1, 24)));
$empresa = ['documento' => '11222333000181', 'nome' => 'F. D. D. SERVICOS LTDA'];
$processosPj = [['tribunal' => 'TJSP / e-SAJ', 'numero' => '10123456720258260114', 'classe' => 'Execução de Título Extrajudicial', 'distribuicao' => '12/03/2025', 'valor' => 'R$ 39.870,00', 'local' => 'Foro de Campinas · 2ª Vara Cível', 'polo' => 'Executado'],
    ['tribunal' => 'TJSP / e-SAJ', 'numero' => '10044556620268260114', 'classe' => 'Execução Fiscal', 'distribuicao' => '04/02/2026', 'valor' => 'R$ 8.430,00', 'local' => 'Foro de Campinas · Vara da Fazenda Pública'],
    ['tribunal' => 'TJSP / e-SAJ', 'numero' => '10009988720248260650', 'classe' => 'Procedimento Comum Cível', 'distribuicao' => '21/08/2024', 'valor' => null, 'local' => 'Foro de Valinhos · 1ª Vara', 'polo' => 'Autor'],
    ['tribunal' => 'TRT2', 'numero' => '10005551220255020001', 'classe' => 'Ação Trabalhista - Rito Ordinário', 'distribuicao' => '02/06/2025', 'valor' => 'R$ 52.000,00', 'local' => '1ª Vara do Trabalho de São Paulo', 'polo' => 'Reclamado'],
    ['tribunal' => 'TRT2', 'numero' => '10007771220245020012', 'classe' => 'Ação Trabalhista - Rito Sumaríssimo', 'distribuicao' => '15/10/2024', 'valor' => 'R$ 18.200,00', 'polo' => 'Reclamada'],
    ['tribunal' => 'TJSP / e-SAJ', 'numero' => '10203040520238260100', 'classe' => 'Monitória', 'distribuicao' => '09/01/2023', 'valor' => 'R$ 6.120,00', 'local' => 'Foro Central Cível'],
    ['tribunal' => 'TJSP / e-SAJ', 'numero' => '10506070820228260100', 'classe' => 'Despejo por Falta de Pagamento', 'distribuicao' => '30/05/2022', 'valor' => 'R$ 14.400,00', 'polo' => 'Réu'],
    ['tribunal' => 'TJSP / e-SAJ', 'numero' => '10908070620218260100', 'classe' => 'Cumprimento de sentença', 'distribuicao' => '11/11/2021', 'valor' => 'R$ 2.310,00'],
    ['tribunal' => 'TJSP / e-SAJ', 'numero' => '10111213420208260100', 'classe' => 'Embargos de Terceiro Cível', 'distribuicao' => '', 'valor' => null],
    ['tribunal' => 'TRT2', 'numero' => '10001112220195020003', 'classe' => 'Carta Precatória', 'distribuicao' => '03/03/2019', 'valor' => null, 'polo' => 'Terceiro interessado']];
$tribunaisPj = array_map(fn ($t) => $t['sigla'] === 'TJSP' ? ['estado' => 'achou', 'n' => 7] + $t : ($t['sigla'] === 'TRT2' ? ['estado' => 'achou', 'n' => 3] + $t : ($t['sigla'] === 'TJTO' ? ['estado' => 'falhou'] + $t : ['estado' => 'nada'] + $t)), $cinquentaETres);
$nenhum = array_map(fn ($t) => ['estado' => 'falhou'] + $t, $cinquentaETres);
$bens = [];
foreach ([['12.340', 'Campinas', 'SP', '2º Registro de Imóveis'], ['12.341', 'Campinas', 'SP', '2º Registro de Imóveis'], ['8.117', 'Valinhos', 'SP', 'Registro de Imóveis'], ['3.902', 'Lavras', 'MG', '1º Ofício']] as [$m, $cidade, $uf, $cart]) {
    $bens[] = ['tipo' => 'imovel_matriculado', 'rotulo' => 'Imóvel matriculado', 'matricula' => $m, 'identificador' => $m, 'cartorio' => $cart, 'municipio' => $cidade, 'uf' => $uf, 'vinculo' => $m === '12.341' ? 'ex_proprietario' : null, 'area_ha' => null, 'endereco' => null, 'fonte' => 'Pesquisa prévia de bens', 'de' => 'pessoa'];
}
$bens[] = ['tipo' => 'imovel_rural', 'rotulo' => 'Imóvel rural', 'matricula' => null, 'identificador' => 'Sítio Boa Vista', 'cartorio' => null, 'municipio' => 'Lavras', 'uf' => 'MG', 'vinculo' => 'proprietario', 'area_ha' => 12.4, 'endereco' => null, 'fonte' => 'SIGEF: parcelas certificadas', 'de' => 'pessoa'];
$bens[] = ['tipo' => 'credito', 'rotulo' => 'Crédito a receber', 'matricula' => null, 'identificador' => null, 'cartorio' => null, 'municipio' => null, 'uf' => null, 'vinculo' => 'credor', 'area_ha' => null, 'endereco' => null, 'fonte' => 'Banco Central: valores a receber', 'de' => 'pessoa'];
$docKit = fn ($doc, $chave, $orgao, $res, $dias, $emitida = true) => ['chave' => $chave, 'documento' => $doc, 'orgao' => $orgao, 'pessoa' => $chave === 'registradores_certidao' ? null : 'HELENA C. DUARTE', 'emissao' => $emitida ? now()->subDays($dias)->format('d/m/Y') : null, 'resultado' => $emitida ? $res : 'Não emitida', 'emitida' => $emitida, 'orientacao' => $emitida ? null : "Peça em {$orgao}."];
$parte = ['documento' => '52998224725', 'nome' => 'ANA PAULA ROCHA'];
$consulta = fn ($n, $papel, $estado, $grupo = 'processos', $etapa = 'processos', $achou = false) => ['nome' => $n, 'sigla' => null, 'uf' => 'SP', 'etapa' => $etapa, 'grupo' => $grupo, 'tema' => App\Services\Relatorios\LeitorResultados::temaDe($grupo), 'estado' => $estado, 'achou' => $achou, 'em' => null, 'pessoa' => $papel ? 'HELENA C. DUARTE' : null, 'papel' => $papel];
$etapas = fn (string $a, string $b) => [['chave' => 'identificacao', 'rotulo' => 'Matrícula', 'estado' => $a], ['chave' => 'principal', 'rotulo' => 'Leitura', 'estado' => $b], ['chave' => 'processos', 'rotulo' => 'Vendedores', 'estado' => $b === 'feita' ? 'atual' : 'pendente'], ['chave' => 'montagem', 'rotulo' => 'Montagem', 'estado' => 'pendente']];
$andImovel = ['iniciado_em' => now()->toIso8601String(), 'totais' => [], 'etapas' => $etapas('feita', 'feita'), 'consultas' => array_merge(array_map(fn ($i) => $consulta('Fonte '.$i, 'vendedor', $i < 9 ? 'feita' : ($i < 11 ? 'agora' : 'fila'), achou: $i === 4), range(1, 14)), array_map(fn ($i) => $consulta('Dono '.$i, 'dono_1', $i < 4 ? 'feita' : 'fila'), range(1, 8)), [$consulta('IPTU', 'prefeitura', 'feita', 'outros')])];
$andBens = ['etapas' => [], 'ufs' => ['SP' => ['estado' => 'ok'], 'MG' => ['estado' => 'consultando'], 'PR' => ['estado' => 'aguardando']], 'consultas' => [$consulta('Prévia SP', null, 'feita', 'imoveis', achou: true), $consulta('Prévia MG', null, 'agora', 'imoveis'), $consulta('SPU', null, 'feita', 'imoveis_uniao'), $consulta('SIGEF', null, 'agora', 'rural'), $consulta('BCB', null, 'fila', 'valores'), $consulta('INPI', null, 'fila', 'marcas')]];
$andLoc = ['etapas' => $etapas('feita', 'atual'), 'consultas' => array_merge(array_map(fn ($i) => $consulta('P'.$i, null, $i < 5 ? 'feita' : 'agora', 'processos'), range(1, 6)), [$consulta('Protesto', null, 'feita', 'protesto'), $consulta('Score', null, 'feita', 'outros'), $consulta('Renda', null, 'agora', 'outros')], array_map(fn ($i) => $consulta('F'.$i, 'fiador', $i < 3 ? 'feita' : 'fila'), range(1, 5)))];
$andKit = ['etapas' => $etapas('feita', 'feita'), 'consultas' => [$consulta('CNDT', 'vendedor', 'feita', 'trabalhista'), $consulta('Certidão cível do TJSP', 'vendedor', 'feita', 'tj_civel'), $consulta('Certidão da Justiça Federal', 'vendedor', 'agora', 'judicial_federal'), $consulta('Protestos', 'vendedor', 'fila', 'protesto')]];
$leve = fn ($d) => ['tipo' => 'documento'] + $d;

// caso => [produto, dados, andamento, resultado, campos do pedido (opcional)]
$casos = [
    'relatorio' => ['posso-comprar', ['tipo' => 'compra', 'imovel' => $imovel], $andImovel, ['semaforo' => 'amarelo', 'gatilhos' => [], 'laudo' => $laudo(false), 'pessoas' => [$pessoa('HELENA C. DUARTE', 'vendedor'), $pessoa('PAULO DUARTE', 'conjuge', ['processos' => []]), ['nome' => 'JOSÉ LIMA', 'papel' => 'dono_anterior', 'consultada' => false, 'motivo' => 'sem_documento', 'fontes' => [], 'processos' => [], 'protestos' => []]], 'paginas' => 38]],
    'anunciar' => ['pronto-para-anunciar', ['tipo' => 'anunciar', 'imovel' => $imovel], $andImovel, ['semaforo' => 'verde', 'gatilhos' => [], 'laudo' => $laudo(true), 'pessoas' => [$pessoa('HELENA C. DUARTE', 'vendedor', ['processos' => []])], 'paginas' => 22]],
    'kit' => ['kit-da-escritura', ['tipo' => 'escritura', 'imovel' => $imovel, 'vendedores' => [$parte, $empresa]], $andKit, ['documentos' => [$docKit('Inteiro teor da matrícula', 'registradores_certidao', '2º Registro de Imóveis de Campinas', 'Com fé pública', 2), $docKit('Certidão de IPTU', 'cnd_imovel_municipal', 'Prefeitura de Campinas', 'Negativa', 3), $docKit('Certidão trabalhista (CNDT)', 'cndt', 'Tribunal Superior do Trabalho', 'Negativa', 3), $docKit('Certidão cível estadual', 'certidao_tj_civel', 'Tribunal de Justiça de São Paulo', 'Negativa', 3), $docKit('Certidão da Justiça Federal', 'certidao_trf', 'Justiça Federal', 'Negativa', 3), $docKit('Protestos', 'protestos', 'tabelionato de protestos da cidade', '', 0, false)], 'paginas' => 41]],
    'locacao' => ['posso-alugar', ['tipo' => 'locacao', 'uf' => 'SP', 'pessoa' => $parte, 'fiador' => ['documento' => '11144477735', 'nome' => 'MARCOS V. ROCHA']], $andLoc, ['semaforo' => 'amarelo', 'rotulo' => 'Alugar com garantia', 'gatilhos' => [['cor' => 'amarelo', 'texto' => 'Renda estimada de 2,6 vezes o aluguel']], 'garantia' => 'Garantia sugerida: o fiador que ela trouxe.', 'fiador' => ['cor' => 'verde', 'rotulo' => 'Fiador aceito', 'gatilhos' => []],
        'conta' => ['aluguel' => 1800.0, 'sugestao' => null, 'inquilino' => ['renda' => 4680.0, 'renda_texto' => 'R$ 4.680,00', 'cobre' => 2.6, 'score' => 712, 'score_faixa' => 'Baixo risco', 'despejos' => 0], 'fiador' => ['renda' => 9100.0, 'renda_texto' => 'R$ 9.100,00', 'cobre' => 5.1, 'score' => 840, 'score_faixa' => 'Baixo risco', 'despejos' => 0, 'outorga' => 'exigida', 'conjuge_nome' => 'SÔNIA ROCHA', 'outros_donos' => []]],
        'pessoas' => [$pessoa('ANA PAULA ROCHA', 'inquilino', ['processos' => [], 'fontes' => array_slice($fontes, 1)]), $pessoa('MARCOS V. ROCHA', 'fiador', ['processos' => []])], 'paginas' => 19]],
    'bens' => ['imoveis-da-pessoa', ['tipo' => 'bens', 'ufs' => ['SP', 'MG', 'PR'], 'pessoa' => $parte], $andBens, ['termometro' => ['faixa' => 'localizados', 'contagens' => ['imovel_matriculado' => 4, 'imovel_rural' => 1]], 'bens' => $bens, 'fontes' => [['nome' => 'Pesquisa prévia de bens', 'uf' => 'SP', 'situacao' => 'positiva'], ['nome' => 'Pesquisa prévia de bens', 'uf' => 'MG', 'situacao' => 'positiva'], ['nome' => 'Pesquisa prévia de bens', 'uf' => 'PR', 'situacao' => 'negativa'], ['nome' => 'Imóveis da União', 'uf' => null, 'situacao' => 'negativa'], ['nome' => 'SIGEF: parcelas certificadas', 'uf' => null, 'situacao' => 'nao_respondeu']], 'paginas' => 14]],
    'bens-nada' => ['imoveis-da-pessoa', ['tipo' => 'bens', 'ufs' => ['SP'], 'pessoa' => $parte], $andBens, ['termometro' => ['faixa' => 'nada', 'contagens' => []], 'bens' => [], 'paginas' => 8]],
    'processos' => ['documento-processos', $leve(['documento' => 'processos', 'pessoa' => ['documento' => '52998224725', 'nome' => 'ROBERTO F. LIMA']]), ['tribunais' => $tribunais(false)], ['pessoas' => [['nome' => 'ROBERTO F. LIMA', 'papel' => 'pessoa', 'fontes' => $fontes, 'processos' => $processos, 'protestos' => []]], 'tribunais' => $tribunais(true)]],
    'processos-limpo-falhas' => ['documento-processos', $leve(['documento' => 'processos', 'pessoa' => $empresa]), ['tribunais' => $cinquentaETres], ['pessoas' => [['nome' => $empresa['nome'], 'papel' => 'pessoa', 'tipo_pessoa' => 'PJ', 'fontes' => [], 'processos' => [], 'protestos' => []]], 'tribunais' => $cinquentaETres], ['devolvido' => 0.95]],
    'processos-pj' => ['documento-processos', $leve(['documento' => 'processos', 'pessoa' => $empresa]), ['tribunais' => $tribunaisPj], ['pessoas' => [['nome' => $empresa['nome'], 'papel' => 'pessoa', 'tipo_pessoa' => 'PJ', 'fontes' => [], 'processos' => $processosPj, 'protestos' => []]], 'tribunais' => $tribunaisPj], ['devolvido' => 0.19]],
    'processos-nenhum-respondeu' => ['documento-processos', $leve(['documento' => 'processos', 'pessoa' => ['documento' => '52998224725', 'nome' => 'ROBERTO F. LIMA']]), ['tribunais' => $nenhum], ['pessoas' => [['nome' => 'ROBERTO F. LIMA', 'papel' => 'pessoa', 'tipo_pessoa' => 'PF', 'fontes' => [], 'processos' => [], 'protestos' => []]], 'tribunais' => $nenhum], ['devolvido' => 4.9]],
    'certidao-nada' => ['documento-certidao-trabalhista', $leve(['documento' => 'certidao-trabalhista', 'uf' => 'SP', 'pessoa' => ['documento' => '52998224725', 'nome' => 'ROBERTO F. LIMA']]), ['tribunais' => [['sigla' => 'TST', 'grau' => null, 'esfera' => 'trabalhista', 'ufs' => [], 'estado' => 'agora', 'n' => 0]]], ['pessoas' => [['nome' => 'ROBERTO F. LIMA', 'papel' => 'pessoa', 'fontes' => [$fontes[2]], 'processos' => [], 'protestos' => []]]]],
    'certidao-consta' => ['documento-protestos', $leve(['documento' => 'protestos', 'uf' => 'SP', 'pessoa' => ['documento' => '52998224725', 'nome' => 'ROBERTO F. LIMA']]), ['tribunais' => []], ['pessoas' => [['nome' => 'ROBERTO F. LIMA', 'papel' => 'pessoa', 'fontes' => [$fonte('Protestos (Cenprot Nacional)', 'protesto', 'positiva', '2 títulos em 1 cartório')], 'processos' => [], 'protestos' => [['cartorio' => '1º Tabelionato', 'cidade' => 'Campinas', 'uf' => 'SP', 'data' => '10/05/2026', 'valor' => 1240.5], ['cartorio' => '1º Tabelionato', 'cidade' => 'Campinas', 'uf' => 'SP', 'data' => '02/07/2026', 'valor' => 980.0]]]]]],
    'certidao-naosaiu' => ['documento-debitos-federais', $leve(['documento' => 'debitos-federais', 'uf' => 'SP', 'pessoa' => ['documento' => '52998224725', 'nome' => 'ROBERTO F. LIMA']]), ['tribunais' => []], ['pessoas' => [['nome' => 'ROBERTO F. LIMA', 'papel' => 'pessoa', 'fontes' => [$fonte('CND Federal (Receita e PGFN)', 'fiscal', 'indeterminada', 'A Receita não emitiu a certidão pela internet')], 'processos' => [], 'protestos' => []]]]],
    'cartorio' => ['documento-certidao-onus', $leve(['documento' => 'certidao-onus', 'imovel' => $imovel]), ['cartorio' => ['pedido_em' => now()->subMinutes(40)->toIso8601String(), 'aceito_em' => now()->subMinutes(38)->toIso8601String(), 'numero' => 'S123']], []],
    'inteiro-teor' => ['documento-inteiro-teor', $leve(['documento' => 'inteiro-teor', 'imovel' => $imovel]), ['cartorio' => ['pedido_em' => now()->subMinutes(40)->toIso8601String(), 'aceito_em' => now()->subMinutes(38)->toIso8601String(), 'numero' => 'S123']], []],
    'matricula' => ['documento-leitura-matricula', $leve(['documento' => 'leitura-matricula', 'leitura' => ['anexo' => 'x']]), ['iniciado_em' => now()->toIso8601String()], null],
];
$endereco = fn (array $s = []) => ['endereco' => $s + ['situacao' => 'achou', 'principal' => ['rua' => 'Rua das Palmeiras, 418', 'complemento' => 'Ap 72', 'bairro' => 'Vila Nova', 'cidade' => 'Campinas/SP', 'cep' => '13000-000', 'visto_em' => '12/11/2026'],
    'outros' => [['rua' => 'Avenida Central, 1500', 'complemento' => 'Bloco B, Ap 12', 'bairro' => 'Centro', 'cidade' => 'Valinhos/SP', 'cep' => '13270-000', 'visto_em' => '20/10/2026'], ['rua' => 'Rua Um, 9', 'complemento' => null, 'bairro' => 'Jardim Alto', 'cidade' => 'Campinas/SP', 'cep' => null, 'visto_em' => '02/09/2026']],
    'total' => 5, 'antigo' => false, 'telefones' => [['numero' => '(19) 90000-0001', 'visto_em' => '12/11/2026'], ['numero' => '(19) 3000-0002', 'visto_em' => null]], 'nome_confere' => true, 'falecido' => false],
    'pessoas' => [['nome' => 'ROBERTO F. LIMA', 'papel' => 'pessoa', 'tipo_pessoa' => 'PF', 'consultada' => false, 'fontes' => [], 'processos' => [], 'protestos' => []]], 'paginas' => 1];
foreach (['endereco' => [], 'endereco-conferir' => ['antigo' => true, 'principal' => ['rua' => 'Rua das Palmeiras, 418', 'complemento' => null, 'bairro' => 'Vila Nova', 'cidade' => 'Campinas/SP', 'cep' => '13000-000', 'visto_em' => '03/05/2024'], 'nome_confere' => false, 'falecido' => true, 'outros' => [], 'telefones' => []],
    'endereco-vazio' => ['situacao' => 'sem_cadastro', 'principal' => null, 'outros' => [], 'total' => 0, 'telefones' => [], 'nome_confere' => null]] as $caso => $s) {
    $casos[$caso] = ['documento-endereco-recente', $leve(['documento' => 'endereco-recente', 'uf' => '', 'pessoa' => ['documento' => '52998224725', 'nome' => 'ROBERTO F. LIMA', 'finalidade' => 'Contato com o dono para proposta']]), ['tribunais' => []], $endereco($s)];
}
// Localizar pessoa (18/12/2026): a base de localização sozinha, as duas juntas e o CPF pelo nome.
$local = ['bases' => ['localizacao'], 'faltou' => [], 'emails' => ['roberto.lima@exemplo.com.br', 'contato@exemplo.com.br']];
$semData = fn (array $x) => array_map(fn ($v) => ['visto_em' => null] + $v, $x);
$base = $endereco()['endereco'];
foreach (['contatos' => ['contatos-enderecos', ['situacao' => 'sem_data', 'principal' => null, 'outros' => $semData($base['outros']), 'total' => 2, 'telefones' => $semData($base['telefones'])] + $local],
    'localizacao' => ['endereco-completo', ['principal' => $base['principal'] + ['bases' => 2], 'outros' => [$base['outros'][0], ['visto_em' => null] + $base['outros'][1]], 'bases' => ['quod', 'localizacao']] + $local],
    'localizacao-faltou' => ['endereco-completo', ['situacao' => 'sem_data', 'principal' => null, 'outros' => $semData($base['outros']), 'total' => 2, 'telefones' => [], 'faltou' => ['quod']] + $local]] as $caso => [$doc, $s]) {
    $casos[$caso] = ['documento-'.$doc, $leve(['documento' => $doc, 'uf' => '', 'pessoa' => ['documento' => '52998224725', 'nome' => 'ROBERTO F. LIMA', 'finalidade' => 'Contato com o dono para proposta']]), ['tribunais' => []], $endereco($s)];
}
$candidato = fn (string $cpf, ?string $nasc, ?string $sexo) => ['nome' => 'Maria Aparecida dos Santos', 'cpf' => $cpf, 'nascimento' => $nasc, 'sexo' => $sexo];
foreach (['cpf-nome' => [$candidato('529.982.247-25', '01/01/1990', 'Feminino'), $candidato('111.444.777-35', '10/05/1968', 'Feminino'), $candidato('390.533.447-05', null, null)], 'cpf-nome-nada' => []] as $caso => $lista) {
    $casos[$caso] = ['documento-cpf-pelo-nome', $leve(['documento' => 'cpf-pelo-nome', 'uf' => '', 'pessoa' => ['nome' => 'MARIA APARECIDA DOS SANTOS', 'finalidade' => 'Achar o dono do imóvel']]), ['tribunais' => []],
        ['candidatos' => ['situacao' => $lista === [] ? 'nada' : 'achou', 'total_base' => $lista === [] ? 0 : 38, 'lista' => $lista], 'pessoas' => [], 'paginas' => 1]];
}
$area = app(AreaFicha::class);
foreach (['52998224725', '11144477735', '11222333000181', '63112970000107'] as $doc) {
    App\Models\FichaPessoa::create(['user_id' => $conta->id, 'nome' => 'Exemplo', 'documento' => $doc, 'tipo' => strlen($doc) === 14 ? 'PJ' : 'PF']);
}
foreach (['relatorio', 'anunciar', 'locacao'] as $tipo) {
    $casos[$tipo][3]['pessoas'][0]['documento'] = '52998224725';
    if (isset($casos[$tipo][3]['pessoas'][1])) {
        $casos[$tipo][3]['pessoas'][1]['documento'] = '11144477735';
    }
}
$casos['certidao-pj'] = $casos['certidao-nada'];
$casos['certidao-pj'][1]['pessoa'] = $empresa;
$casos['certidao-pj'][3]['pessoas'][0]['nome'] = $empresa['nome'];

$telas = app(PedidoTela::class);
$saida = [];
$id = 900100;
foreach ($casos as $caso => $def) {
    [$produto, $dados, $andamento, $resultado] = $def;
    foreach (['processando', 'resultado'] as $fase) {
        $pronto = $fase === 'resultado';
        $d = $dados + ['motor' => array_filter(['resultado' => $pronto ? $resultado : null, 'leitura' => $pronto && $caso === 'matricula' ? $leitura : null])];
        $p = (new FichaPedido)->forceFill(['id' => ++$id, 'token' => str_pad('k7M2x9Qa4FzT'.$id, 40, 'x'), 'produto' => $produto, 'user_id' => $conta->id, 'autor_user_id' => $conta->id, 'status' => $pronto ? FichaPedido::PRONTO : FichaPedido::EM_PRODUCAO,
            'dados' => $d, 'valor' => ['documento-processos' => 4.9, 'documento-endereco-recente' => 9.9, 'documento-contatos-enderecos' => 19.9, 'documento-endereco-completo' => 24.9, 'documento-cpf-pelo-nome' => 9.9][$produto] ?? 129.0, 'emolumento' => $produto === 'documento-processos' || App\Support\Ficha\DocumentosFicha::exigeLogin($produto) ? 0 : 44.1, 'devolvido' => $def[4]['devolvido'] ?? 0, 'arquivo_path' => $pronto ? 'arquivos/1/x.pdf' : null, 'pdf_expira_em' => now()->addMonths(6), 'created_at' => now()->subHour(), 'pago_em' => now()->subMinutes(42), 'avisado_pronto_em' => now()]);
        $p->setRelation('autor', $conta)->setRelation('relatorio', null)->setRelation('pagamento', null)->setRelation('user', $conta);
        $c = $area->cartao($p, $conta);
        $tela = $telas->de($p, $c, $andamento);
        $identificacoes = $pronto ? App\Support\Ficha\FichaDaPessoa::identificacoes($p) : [];
        $saida[$caso.'-'.$fase] = ['html' => view('ficha.pedido', ['titulo' => $c['titulo'], 'descricao' => 'x', 'canonical' => 'x', 'privado' => true, 'c' => $c, 'tela' => $tela, 'identificacoes' => $identificacoes, 'logado' => true, 'daConta' => true, 'errors' => new Illuminate\Support\ViewErrorBag])->render(),
            'andamento' => $pronto ? null : ['status' => 'producao', 'final' => false, 'tela' => $tela['dados'] ?? null]];
        if ($caso === 'relatorio' && $pronto) {
            foreach (['simples' => FichaPedido::PRONTO, 'pix' => FichaPedido::AGUARDANDO_PAGAMENTO, 'expirado' => FichaPedido::EXPIRADO] as $nome => $status) {
                $modelo = clone $p;
                $modelo->status = $status;
                $c = $area->cartao($modelo, $conta);
                $saida[$nome] = ['html' => view('ficha.pedido', ['titulo' => $c['titulo'], 'descricao' => 'x', 'canonical' => 'x', 'privado' => true, 'c' => $c, 'tela' => null, 'logado' => true, 'daConta' => true, 'errors' => new Illuminate\Support\ViewErrorBag])->render()];
            }
        }
        if ($pronto) {
            $saida[$caso.'-processando']['chegada'] = ['status' => 'pronto', 'final' => true, 'tela' => $telas->chegada($p, $c)];
        }
    }
}

// A lista de Pedidos, com um pedido em cada situação.
$lista = [];
foreach ([['relatorio', FichaPedido::EM_PRODUCAO], ['relatorio', FichaPedido::PRONTO], ['inteiro-teor', FichaPedido::EM_PRODUCAO], ['cartorio', FichaPedido::PRONTO], ['locacao', FichaPedido::PRONTO], ['processos', FichaPedido::PRONTO], ['anunciar', FichaPedido::EXPIRADO]] as $i => [$caso, $status]) {
    [$produto, $dados, , $resultado] = $casos[$caso];
    $lista[] = $area->cartao((new FichaPedido)->forceFill(['id' => 900200 + $i, 'token' => str_pad('Ab'.$i, 40, 'q'), 'produto' => $produto, 'user_id' => $conta->id, 'autor_user_id' => $i === 3 ? 900002 : $conta->id, 'status' => $status,
        'dados' => $dados + ['motor' => array_filter(['resultado' => $resultado])], 'valor' => 129, 'emolumento' => 0, 'devolvido' => 0, 'arquivo_path' => 'x.pdf', 'created_at' => now()->subHours($i * 19), 'avisado_pronto_em' => now()])
        ->setRelation('autor', $i === 3 ? (new App\Models\User)->forceFill(['id' => 900002, 'name' => 'Paulo', 'sobrenome' => 'Reis', 'email' => 'p@exemplo.com.br']) : $conta)->setRelation('relatorio', null)->setRelation('pagamento', null)->setRelation('user', $conta), $conta);
}
Auth::setUser($conta);
$esperando = $area->cartao((new FichaPedido)->forceFill(['id' => 900300, 'token' => str_repeat('z', 40), 'produto' => 'posso-comprar', 'user_id' => $conta->id, 'autor_user_id' => $conta->id, 'status' => FichaPedido::AGUARDANDO_PAGAMENTO, 'dados' => ['tipo' => 'compra', 'imovel' => $imovel], 'valor' => 173.1, 'emolumento' => 44.1, 'created_at' => now()])
    ->setRelation('autor', $conta)->setRelation('relatorio', null)->setRelation('pagamento', null)->setRelation('user', $conta), $conta);
foreach (['lista' => $lista, 'lista-vazia' => []] as $nome => $itens) {
    $html = view('ficha.area.pedidos', ['titulo' => 'Pedidos', 'descricao' => 'x', 'canonical' => 'x', 'privado' => true, 'errors' => new Illuminate\Support\ViewErrorBag,
        'pedidos' => new Illuminate\Pagination\Paginator($itens, 20, 1), 'esperando' => $itens === [] ? [] : [$esperando]])->render();
    $saida[$nome] = ['html' => $html, 'andamento' => null];
}
// As vitrines: Relatórios (com tudo aberto e com os que ainda são "Em breve") e Consultas (com tudo à venda, e vindo da página da pessoa).
app()->instance('ficha.consultas_pessoa', array_fill_keys(array_keys(App\Support\Ficha\VitrineConsultas::CARDS['pessoa']), ['SP' => ['PF' => 4.9, 'PJ' => 4.9], 'MG' => ['PF' => 12.9, 'PJ' => 4.9]]));
$localizar = fn (float $v) => ['SP' => ['PF' => $v, 'PJ' => null]];
app()->instance('ficha.consultas_pessoa', ['endereco-recente' => $localizar(9.9), 'contatos-enderecos' => $localizar(19.9), 'endereco-completo' => $localizar(24.9), 'cpf-pelo-nome' => $localizar(9.9)] + app('ficha.consultas_pessoa'));
$base = ['descricao' => 'x', 'canonical' => 'x', 'privado' => true, 'errors' => new Illuminate\Support\ViewErrorBag];
foreach (['relatorios' => 'todos', 'relatorios-em-breve' => 'admin'] as $nome => $portao) {
    foreach (['ficha_posso_alugar', 'ficha_kit_escritura', 'ficha_vigia'] as $chave) {
        config()->set('app.'.$chave, $chave === 'ficha_posso_alugar' ? 'todos' : $portao);
    }
    if ($portao === 'todos') {
        $saida['inicio'] = ['html' => view('ficha.inicio', $base + [
            'titulo' => 'Ficha do Imóvel',
            'relatorios' => App\Support\Ficha\VitrineRelatorios::todos(publico: true),
            'planos' => collect(),
        ])->render(), 'andamento' => null];
    }
    $relatorios = App\Support\Ficha\VitrineRelatorios::todos();
    $saida[$nome] = ['html' => view('ficha.area.relatorios', $base + ['titulo' => 'Relatórios', 'relatorios' => $relatorios, 'aPartirDe' => App\Support\Ficha\VitrineConsultas::aPartirDe()])->render(), 'andamento' => null];
}
$documentos = array_values(array_filter(App\Support\Ficha\DocumentosFicha::todos(), fn (array $d) => App\Support\Ficha\DocumentosFicha::vende($d)));
foreach (['consultas' => null, 'consultas-pessoa' => ['id' => 'abc', 'nome' => 'Helena Cristina Duarte', 'documento' => '529.982.247-25']] as $nome => $daPessoa) {
    $saida[$nome] = ['html' => view('ficha.area.consultas', $base + ['titulo' => 'Consultas', 'daPessoa' => $daPessoa, 'relatorio' => $relatorios[0],
        'grupos' => App\Support\Ficha\VitrineConsultas::grupos($documentos, $daPessoa !== null ? 'pessoa' : null)])->render(), 'andamento' => null];
}
echo json_encode($saida, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
