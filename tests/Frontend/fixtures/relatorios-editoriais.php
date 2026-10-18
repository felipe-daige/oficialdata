<?php
require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Facades\Http::preventStrayRequests();
$tipo = $argv[1] ?? 'essencial';
$modo = $argv[2] ?? 'normal';
$pf = $modo !== 'pj';
$pedido = (new App\Models\RelatorioPedido)->forceFill(['id'=>99010,'tipo'=>$tipo,'tipo_pessoa'=>$pf?'PF':'PJ','documento'=>$pf?'52998224725':'00123456000199','nome_informado'=>'PESSOA DEMONSTRATIVA','ufs'=>['SP'],'finalidade'=>'Demonstração de layout','composicao'=>[]]);
$nome = $pf ? 'PESSOA DEMONSTRATIVA' : 'EMPRESA DEMONSTRATIVA LTDA.';
$valor = match($modo) {'centavos'=>'R$ 6.250,50','grande'=>'R$ 123.456,78','faixa'=>'De R$ 3.000,00 a R$ 6.000,00','vazio'=>null,default=>'R$ 6.000,00'};
$semaforo=['cor'=>'amarelo','rotulo'=>'Atenção','hex'=>'#d97706','gatilhos'=>[['chave'=>'tjsp_esaj_primeiro_grau','texto'=>'Dois processos cíveis listados; confira o polo e a fase.','cor'=>'amarelo']]];
$fonte=fn($chave,$rotulo,$grupo,$situacao='negativa')=>['chave'=>$chave,'rotulo'=>$rotulo,'grupo'=>$grupo,'situacao'=>$situacao,'uf'=>'SP','status_texto'=>$situacao==='negativa'?'Negativa':'Positiva','bloco'=>[],'comprovante'=>null];
$certidoes=[$fonte('cnd_federal','Certidão federal','fiscal'),$fonte('cndt','Certidão trabalhista','trabalhista'),$fonte('tjsp_civel','Certidão cível','tj_civel')];
$dividas=[$fonte('pgfn_devedores','Dívida ativa · PGFN','divida'),$fonte('protestos','Protestos','protesto')];
$sancoes=[$fonte('ceis','Sanções · CEIS','sancao')];
$proc=[];foreach(range(1,$modo==='extenso'?35:2) as $i) $proc[]=['numero'=>sprintf('100%04d-00.2026.8.26.0001',$i),'tribunal'=>'TJSP','classe'=>'Procedimento comum cível','assunto'=>'Cobrança','distribuicao'=>'01/09/2026','valor'=>'R$ 12.500,00','partes'=>'Parte demonstrativa','local'=>'São Paulo','polo'=>'passivo'];
$processos=[['chave'=>'tjsp_esaj_primeiro_grau','rotulo'=>'TJSP · 1º grau','uf'=>'SP','situacao'=>'positiva','total'=>count($proc),'mostrados'=>$proc,'aviso'=>null]];
$comum=['comCapa'=>false,'pedido'=>$pedido,'nome'=>$nome,'emitidoEm'=>'13/10/2026 10:00','hashDoc'=>'DEMONSTRACAO99010','marcaDagua'=>false];
if(in_array($tipo,['essencial','completo'])) {
 $meta=['origem'=>'Bureau de crédito · base privada','em'=>'13/10/2026','situacao'=>'positiva'];
 $d=$comum+['tituloRelatorio'=>$tipo==='completo'?'Relatório Completo':'Relatório Essencial','alvo'=>['nome'=>$nome,'documento'=>$pedido->documentoFormatado(),'tipo_pessoa'=>$pedido->tipo_pessoa,'ufs'=>['SP'],'finalidade'=>'Demonstração de layout'],'semaforo'=>$semaforo,'achados'=>['Dois processos listados.'],'identificacao'=>['Situação cadastral'=>'REGULAR','Nome'=>$nome],'vinculos'=>[],'certidoes'=>$certidoes,'processos'=>$processos,'dividas'=>$dividas,'sancoes'=>$sancoes,'privada'=>['Endereço'=>'Rua de Demonstração, 100 · São Paulo/SP'],'nao_responderam'=>[],'nao_consultadas'=>[],'ufs_sem_cobertura'=>[],'totais'=>['consultadas'=>7,'nao_responderam'=>0],'hash'=>'DEMONSTRACAO99010','rotuloPrivada'=>'Base própria · endereços','anexos'=>[],'empresasAprofundadas'=>[],'leitura'=>['texto'=>'Leitura de demonstração.','origem'=>'regra'],
 'credito'=>['score'=>$meta+['score'=>680,'score_faixa'=>'Intermediário','total_registros'=>1,'valor_total'=>'R$ 850,00','negativacoes'=>'Apontamentos informados','registros'=>[['informante'=>'CREDOR DEMONSTRATIVO','data_debito'=>'01/08/2026','valor'=>'R$ 850,00']]],'renda'=>$meta+['renda_presumida'=>$valor,'renda_familiar'=>'R$ 10.250,50','classe_economica'=>'B'],'cadastro'=>$meta+['nome'=>$nome,'data_nascimento'=>'01/01/1980','situacao_origem'=>'REGULAR']]];
 $view='essencial';
} elseif($tipo==='inquilino') {
 $d=$comum+['documento'=>$pedido->documentoFormatado(),'aluguel'=>2500,'ufs'=>['SP'],'parecer'=>['cor'=>'amarelo','hex'=>'#d97706','rotulo'=>'Aprovar com garantia','gatilhos'=>[['cor'=>'amarelo','texto'=>'Renda presumida abaixo da referência de três aluguéis.']],'sugestao'=>'Solicite comprovação de renda e avalie a garantia.','renda_multiplo'=>$modo==='vazio'?null:2.4],
 'credito'=>['situacao'=>'negativa','score'=>680,'faixa'=>'Intermediário','mensagem'=>null,'registros'=>[]], 'renda'=>['valor_texto'=>$valor,'familiar_texto'=>'R$ 10.250,50','classe'=>'B'],'ccf'=>null,'restricoesSocios'=>null,'dividas'=>$dividas,'certidoes'=>$certidoes,'locacao'=>['reu'=>[],'sem_polo'=>[]],'processos'=>$processos,'identificacao'=>['Nome'=>$nome,'Situação cadastral'=>'REGULAR'],'socios'=>[],'naoResponderam'=>[],'naoConsultadas'=>[],'ufsSemCobertura'=>[],'ufsSemCertidaoCivel'=>[],'leitura'=>['texto'=>'Texto de demonstração.']];$view=$tipo;
} else {
 $d=$comum+['imovel'=>['matricula'=>'12345','cartorio'=>'1','municipio'=>'São Paulo','uf'=>'SP'],'leituraModel'=>null,'leituraDados'=>$modo==='vazio'?null:['imovel'=>['matricula'=>'12345','cartorio'=>'1º Registro de Imóveis','endereco'=>'Rua de Demonstração, 100','area'=>'85 m²'],'proprietarios_atuais'=>[['nome'=>$nome,'documento'=>$pedido->documento,'ato'=>'R.2']],'cadeia'=>[],'onus_vigentes'=>[['ato'=>'R.8','tipo'=>'alienação fiduciária','credor'=>'BANCO DEMONSTRATIVO']],'onus_cancelados'=>[]], 'leituraAlertas'=>[],'visualizacao'=>true,'conferencia'=>['vendedores'=>[['nome'=>$nome,'documento'=>$pedido->documento,'resultado'=>'confere','por'=>'documento']],'nao_informados'=>[]], 'vendedores'=>[['nome'=>$nome,'documento'=>$pedido->documento,'semaforo'=>$semaforo,'linhas'=>array_merge($certidoes,$dividas),'processos'=>$proc]],'donos'=>[],'donosSemDocumento'=>[],'prefeitura'=>[],'prefeituraSolicitada'=>true,'municipioImovel'=>'São Paulo','checklist'=>[['Conferir o ônus na certidão atualizada','A baixa precisa constar no documento.'],['Obter a certidão municipal','Débitos de IPTU não foram verificados.']],'semaforo'=>['cor'=>'amarelo','hex'=>'#d97706','rotulo'=>'Atenção','gatilhos'=>[['cor'=>'amarelo','texto'=>'A leitura indica um ônus vigente.']]],'semResposta'=>['Certidão municipal'],'estornoLeitura'=>0,'leituraTexto'=>['texto'=>'Texto de demonstração.']];$view='imovel';
}
if ($modo==='vazio' && $tipo!=='imovel') {
 $d['processos']=[];$d['certidoes']=[];$d['dividas']=[];
 if(isset($d['semaforo']))$d['semaforo']['gatilhos']=[];
}
echo App\Support\Reports\ParecerPdf::render('reports.relatorio.'.$view,$d);
