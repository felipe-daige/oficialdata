<?php

namespace App\Services\Rpa;

use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Geo\LeitorWmsPonto;
use App\Services\Consultas\PortalTransparencia\EndpointCgu;
use App\Services\Consultas\Providers\GeoSampaProvider;
use App\Services\Consultas\Providers\MptCertidoesProvider;
use App\Support\Egresso\CadeiaIncompleta;
use App\Support\Egresso\Egresso;
use App\Support\Egresso\Saida;
use App\Support\Monitoramento\TribunalCnj;
use Illuminate\Support\Facades\Http;

/** Dados públicos sem alvo/solver/emissão. Usa o vigia compartilhado, nunca gates comerciais. */
class CanariosHttpPublicos
{
    public const INTERVALO_MINUTOS = 360;

    /** Reteste de alvo em falha. */
    public const RETESTE_MINUTOS = 10;

    /**
     * Reteste do DataJud: a API do CNJ responde 429 por fila cheia (docs/provedores/cnj/README.md). Com
     * dezenas de índices fora, insistir de 10 em 10 min eram 2 a 3 mil chamadas por dia (03/12/2026).
     */
    public const RETESTE_DATAJUD_MINUTOS = 60;

    /** Os índices do DataJud são uma origem só: avisam juntos (`JuntasSessaoVigia`). */
    public static function ehDataJud(string $alvo): bool
    {
        return str_starts_with($alvo, 'http_datajud_');
    }

    /** @return array<string, array<string, mixed>> contrato de cada entrada/camada, sem segredos */
    public static function catalogo(): array
    {
        $alvos = [
            'http_siam' => ['rotulo' => 'SIAM · formulário público', 'provider' => 'siam',
                'config' => 'consultas.providers.siam.base_url', 'caminho' => '/index.jsp',
                'campos' => ['cpf_cnpj', 'cpf_cnpj_emp'], 'tipo' => 'formulario'],
            'http_spu' => ['rotulo' => 'SPU · entrada pública CPF/CNPJ', 'provider' => 'spu_cadastro',
                'config' => 'consultas.providers.spu_cadastro.base_url', 'caminho' => '/Cadastro/Cad_ConsPedido.asp',
                'campos' => ['SelRIP', 'TextRip'], 'opcoes' => ['SelRIP' => ['CPF', 'CNPJ']], 'tipo' => 'formulario'],
            'http_datageo' => ['rotulo' => 'DataGEO · áreas contaminadas CETESB', 'provider' => 'datageo',
                'config' => 'consultas.providers.datageo.base_url', 'tipo' => 'wfs',
                'camada' => 'datageo:VWM_AREAS_CONTAMINADAS_GEODADOS_CETESB_PTO',
                'campos' => ['Razao_Social', 'Municipio', 'Classificacao_Atual', 'MGEOM']],
            // CAR: a camada de MG representa as 27 (mesmo GeoServer, mesmo esquema). 20/10/2026.
            'http_sicar' => ['rotulo' => 'SICAR · WFS de imóveis do CAR', 'provider' => 'sicar_wfs',
                'config' => 'consultas.providers.sicar_wfs.base_url', 'tipo' => 'wfs',
                'camada' => 'sicar:sicar_imoveis_mg',
                'campos' => ['cod_imovel', 'status_imovel', 'area', 'condicao', 'municipio', 'm_fiscal', 'tipo_imovel', 'geo_area_imovel']],
            'http_siare' => ['rotulo' => 'SIARE MG · formulário de protesto', 'provider' => 'siare_mg',
                'config' => 'consultas.providers.siare_mg.base_url', 'query' => ['ACAO' => 'VISUALIZAR'],
                'campos' => ['ACAO', 'identificacao', 'numeroIdentificacao'], 'tipo' => 'formulario',
                'opcoes_rotulos' => ['identificacao' => ['CPF', 'CNPJ']], 'ipv4' => true],
            'http_inpi' => ['rotulo' => 'INPI · sessão anônima e formulário titular', 'provider' => 'inpi_pepi',
                'config' => 'consultas.providers.inpi_pepi.base_url', 'caminho' => '/jsp/marcas/Pesquisa_titular.jsp',
                'preparar_caminho' => '/servlet/LoginController?action=login',
                'campos' => ['cpf_cgc_numINPI', 'nomeTitular', 'registerPerPage', 'Action', 'precisao', 'tipoPesquisa'],
                'tipo' => 'formulario'],
        ];
        // Portas das certidões próprias (20/10/2026): a página de entrada que o próprio robô abre antes
        // de enviar. Campos medidos num GET de cada origem nesse dia; o captcha nunca é resolvido.
        foreach (['tjsp' => 'TJSP', 'tjms' => 'TJMS', 'tjal' => 'TJAL'] as $tribunal => $sigla) {
            $alvos['http_saj_'.$tribunal] = ['rotulo' => $sigla.' · formulário de certidão (e-SAJ)', 'provider' => 'saj_certidoes',
                'config' => 'consultas.providers.saj_certidoes.portais.'.$tribunal, 'caminho' => '/sco/abrirCadastro.do',
                // Sem `form_id`: o form do e-SAJ se identifica por `name`, e o canário compara `id`.
                'slugs' => ['saj-certidoes/'.$tribunal.'/pedido'], 'tipo' => 'formulario',
                'campos' => ['entity.cdModelo', 'entity.tpPessoa', 'entity.nmPesquisa', 'entity.nuCpfFormatado', 'entity.nuCnpjFormatado']];
        }
        $alvos += [
            'http_bombeiros_sp' => ['rotulo' => 'Bombeiros SP · pesquisa de AVCB', 'provider' => 'bombeiros_sp',
                'config' => 'consultas.providers.bombeiros_sp.base_url', 'caminho' => '/Publico/PesquisarAVCBLogradouro.aspx',
                'form_id' => 'form1', 'tipo' => 'formulario',
                'campos' => ['__VIEWSTATE', 'MunicipioPesquisa', 'txtLogradouroPesquisa', 'txtNumero', 'Captcha$txtCaptcha']],
            'http_cadin_sp' => ['rotulo' => 'CADIN SP · pesquisa de débito', 'provider' => 'cadin_sp',
                'config' => 'consultas.providers.cadin_sp.base_url', 'caminho' => '/Pesq_Deb.aspx',
                'form_id' => 'Form1', 'tipo' => 'formulario', 'campos' => ['__VIEWSTATE', 'txt_CNPJ', 'cmd_Pesq'],
                'regex' => '/CaptchaImage\.aspx\?guid=/i'],
            'http_cnj_improbidade' => ['rotulo' => 'CNJ · consulta de improbidade', 'provider' => 'cnj_improbidade',
                'config' => 'consultas.providers.cnj_improbidade.base_url', 'caminho' => '/consultar_requerido.php',
                'form_id' => 'frmConsulta', 'tipo' => 'formulario', 'campos' => ['tipoPessoa', 'num_cpf_cnpj', 'nom_requerido']],
            'http_stj_certidao' => ['rotulo' => 'STJ · emissão de certidão', 'provider' => 'stj_certidoes',
                'config' => 'consultas.providers.stj_certidoes.url', 'caminho' => '/processo/certidao/emitir',
                'tipo' => 'formulario', 'campos' => ['certidaoTipo', 'parteNome', 'parteCPF', 'parteCNPJ']],
            'http_tjrs_certidao' => ['rotulo' => 'TJRS · alvará de folha corrida', 'provider' => 'tjrs_certidoes',
                'config' => 'consultas.providers.tjrs_certidoes.url', 'caminho' => '/proc/alvara/',
                'form_id' => 'alvara', 'tipo' => 'formulario', 'campos' => ['tipoDocumento', 'tipoPessoa', 'nome', 'cpf', 'cnpj'],
                'regex' => '/gera_alvara\.php/'],
        ];
        // TRF1: a consulta pública virou SPA (PJe 2.x) em 01/11/2026 e o `.seam` morreu. A porta é a
        // mesma API do provider, perguntada pelo número zerado — vazio legítimo em 0,1 s (13/11/2026).
        // Captcha religado no servidor devolve erro sem token, e isso reprova o contrato.
        foreach ([1 => 'primeiro', 2 => 'segundo'] as $grau => $nome) {
            $alvos['http_trf1_'.$grau.'g'] = ['rotulo' => 'TRF1 · API da consulta pública '.$grau.'º grau',
                'provider' => 'trf1_pje', 'config' => 'consultas.providers.trf1_pje.url_'.$nome.'_grau',
                // Um host por grau: o canário de um grau só responde pela fonte dele (03/12/2026). Sem isto
                // o 2º grau bloqueado tirou da venda o 1º, que funcionava, de 30/11 a 03/12.
                'slugs' => ['trf1-pje/'.$nome.'-grau'],
                'habilitado_config' => 'consultas.providers.trf1_pje.habilitado',
                'caminho' => '/consultapublica/api/v1/processos', 'ipv4' => true, 'tipo' => 'json',
                'query' => ['page' => 0, 'size' => 1, 'numeroProcesso' => '0000000-00.0000.4.01.0000'],
                'campos_tipados' => ['result' => 'array', 'pageInfo.count' => 'int'],
                'valores' => ['status' => 'ok', 'result' => [], 'pageInfo.count' => 0]];
        }
        // APIs JSON sem documento (20/10/2026, medidas com `medir()` antes de entrar): desafio de captcha
        // que nunca é resolvido, lista de opções, ou filtro inexistente que devolve vazio. Saída direta.
        $alvos += [
            // Desafio Altcha das emissões CNI/CNP/contas. A consolidada mora em outro host, cujo firewall
            // recusa qualquer GET sem CNPJ: fica sem teste de porta.
            'http_tcu_certidoes' => ['rotulo' => 'TCU · desafio do captcha das certidões', 'provider' => 'tcu_certidoes',
                'config' => 'consultas.providers.tcu_certidoes.base_url_cni', 'caminho' => '/captcha', 'tipo' => 'json',
                'slugs' => ['tcu/cni', 'tcu/cnp', 'tcu/contas-irregulares', 'tcu/contas-irregulares-eleitoral'],
                'campos_tipados' => ['signature' => 'string', 'parameters.nonce' => 'string', 'parameters.salt' => 'string',
                    'parameters.keyPrefix' => 'string', 'parameters.cost' => 'int'],
                'regex' => '/"algorithm"\s*:\s*"PBKDF2\/SHA-(256|384|512)"/'], // os que o `AltchaPow` resolve
            'http_bcb_svr' => ['rotulo' => 'BCB · captcha de valores a receber', 'provider' => 'bcb_svr',
                'config' => 'consultas.providers.bcb_svr.base_url', 'caminho' => '/captcha', 'tipo' => 'json',
                'cabecalhos' => ['Referer' => 'https://valoresareceber.bcb.gov.br/publico/'],
                'campos_tipados' => ['imagemBase64' => 'string', 'hash' => 'string']],
            'http_tjmt_sec' => ['rotulo' => 'TJMT · opções do SEC (1º grau)', 'provider' => 'tjmt_sec',
                'config' => 'consultas.providers.tjmt_sec.api', 'caminho' => '/valueslists', 'tipo' => 'json',
                'habilitado_config' => 'consultas.providers.tjmt_sec.habilitado',
                'slugs' => ['tjmt-sec/1/civel', 'tjmt-sec/1/criminal', 'tjmt-sec/1/eleitoral'],
                'cabecalhos' => ['Origin' => 'https://sec.tjmt.jus.br', 'Referer' => 'https://sec.tjmt.jus.br/'],
                'campos_tipados' => ['tipoCertidao' => 'array', 'tipoSituacao' => 'array', 'tipoParte' => 'array',
                    'tipoAcao' => 'array', 'estados' => 'array']],
            'http_tjmt_sec2' => ['rotulo' => 'TJMT · pedido público do sec2gestao (2º grau)', 'provider' => 'tjmt_sec',
                'config' => 'consultas.providers.tjmt_sec.sec2', 'caminho' => '/pedido/consulta-publica', 'tipo' => 'json',
                'habilitado_config' => 'consultas.providers.tjmt_sec.habilitado',
                'slugs' => ['tjmt-sec/2/civel', 'tjmt-sec/2/criminal', 'tjmt-sec/2/eleitoral'],
                'query' => ['tipoConsulta' => 'codigoPedido', 'busca' => '0'], 'raiz' => 'lista_vazia',
                'cabecalhos' => ['Origin' => 'https://sec.tjmt.jus.br', 'Referer' => 'https://sec.tjmt.jus.br/']],
            'http_tjdft_certidao' => ['rotulo' => 'TJDFT · validação de certidão (CNC)', 'provider' => 'tjdft_certidoes',
                'config' => 'consultas.providers.tjdft_certidoes.url', 'caminho' => '/api/ext/certidoes_codigo_validacao',
                'tipo' => 'json', 'query' => ['codigo' => '0'], 'raiz' => 'lista_vazia'],
            // Sem processo a API responde 204, e rota desconhecida 404: o 204 prova a rota, não o JSON.
            'http_tjba_saj' => ['rotulo' => 'TJBA · API do acervo SAJ', 'provider' => 'tjba_saj',
                'config' => 'consultas.providers.tjba_saj.url', 'caminho' => '/numProcessoCnj/00000000000000000000',
                'habilitado_config' => 'consultas.providers.tjba_saj.habilitado', 'tipo' => 'json', 'http_esperado' => 204],
        ];
        foreach (['1g' => 'primeiro-grau', '2g' => 'segundo-grau'] as $grau => $nome) {
            $alvos['http_pje_tjdft_'.$grau] = ['rotulo' => 'TJDFT · PJe consulta pública '.$grau[0].'º grau',
                'provider' => 'pje_consulta_publica', 'slugs' => ['pje-consulta-publica/tjdft/'.$nome],
                'config' => 'consultas.providers.pje_consulta_publica.portais.tjdft.'.$nome.'.url', 'caminho' => '/v1/processos',
                'tipo' => 'json', 'query' => ['page' => 0, 'size' => 1, 'numeroProcesso' => '00000000000000000000'],
                'campos_tipados' => ['result' => 'array', 'pageInfo.count' => 'int'],
                'valores' => ['status' => 'ok', 'result' => [], 'pageInfo.count' => 0]];
        }
        // Formulários da leva 2 (20/10/2026), medidos antes de entrar. O captcha só é conferido.
        $alvos += [
            // A Capital mostra os quatro modelos; o interior é a mesma aplicação do CJE.
            'http_tjrj_certidao' => ['rotulo' => 'TJRJ · CJE, porta da Capital', 'provider' => 'tjrj_certidoes',
                'config' => 'consultas.providers.tjrj_certidoes.url', 'caminho' => '/certidao/judicial/solicitarCapital',
                'query' => ['comarca' => 'Capital'], 'form_id' => 'myForm1', 'tipo' => 'formulario', 'campos' => ['TipoModelo'],
                'regex' => '/^(?=.*value="CVCapital")(?=.*value="CRCapital")(?=.*value="AFCapital")(?=.*value="FCCapital")/s'],
            // Número zerado, nunca documento: a origem devolve o formulário do Turnstile, que não é resolvido.
            // Pela mesma saída da fonte (ISP desde 21/12/2026: o IP da VPS leva `500` vazio).
            'http_trf4_consulta' => ['rotulo' => 'TRF4 · consulta processual (Turnstile)', 'provider' => 'trf4_consulta',
                'config' => 'consultas.providers.trf4_consulta.url', 'caminho' => '/controlador.php',
                'ponto_egresso' => 'trf4_consulta',
                'habilitado_config' => 'consultas.providers.trf4_consulta.habilitado',
                'query' => ['acao' => 'consulta_processual_valida_pesquisa', 'txtOrigemPesquisa' => 1, 'selOrigem' => 'TRF',
                    'selForma' => 'NU', 'txtValor' => '00000000000000000000', 'chkMostrarBaixados' => 'S', 'txtDataFase' => '01/01/1970'],
                'form_id' => 'frmValidaPesquisa', 'tipo' => 'formulario',
                'campos' => ['selForma', 'selOrigem', 'txtValor', 'hdnInfraCaptcha', 'sbmContinuar'],
                'regex' => '/class="cf-turnstile"[^>]*data-sitekey="/'],
            // As 24 PRTs são o mesmo Joomla no mesmo servidor (200.142.3.236, 20/10): a PRT2 representa todas.
            'http_mpt_certidao' => ['rotulo' => 'MPT · certidão da PRT2', 'provider' => 'mpt_certidoes',
                'url' => MptCertidoesProvider::paginaDaPrt(2), 'form_id' => 'extratoCertidaonegForm', 'tipo' => 'formulario',
                'campos' => ['codin_criterio_certidao', 'cnpj', 'cpf', 'codigo_autenticidade_consulta'],
                'regex' => '/^(?=.*id="tokenProcedimento" name="[0-9a-f]{32}")(?=.*data-sitekey="'.MptCertidoesProvider::SITEKEY.'")/s'],
            // O município entra na sessão pelo `codAux` (302) e a tela vem depois. Ids do JSF mudam a cada
            // deploy: o contrato é o que o provider lê (classe `cpfOuCnpj`, ViewState, botão, sitekey).
            // Desde 17/12/2026 a CND municipal direta fala com `prefeitura_municipal`, que escolhe WebCidadão ou o
            // DUC de São Paulo por município; o slug separa a porta do WebCidadão.
            'http_webcidadao' => ['rotulo' => 'WebCidadão · certidão de débitos (Piumhi)', 'provider' => 'prefeitura_municipal',
                'slugs' => ['webcidadao/certidao-debitos'],
                'config' => 'consultas.providers.webcidadao.base_url', 'preparar_http' => [302],
                'preparar_caminho' => '/login?'.http_build_query(['pagina' => 'CERTIDAO_DEBITO',
                    'codAux' => config('consultas.cnd_municipal_direta.municipios.mg:piumhi.cod_aux', '9CHJUT')]),
                'caminho' => '/pages/certidaodebitos/certidaodebitos.xhtml', 'tipo' => 'formulario',
                'user_agent' => (string) config('consultas.providers.webcidadao.user_agent'), 'campos' => ['javax.faces.ViewState'],
                'regex' => '/^(?=.*class="[^"]*cpfOuCnpj)(?=.*sitekey:")(?=.*addSubmitParam)/s'],
        ];
        // Leva 3 (20/10/2026, noite), medida antes de entrar. Saída direta, sem documento.
        $uaEproc = (string) config('consultas.providers.eproc.user_agent');
        $alvos += [
            // A emissão é POST com dados do alvo; a porta é a lista de comarcas do mesmo serviço, aberta.
            'http_tjba_certidoes' => ['rotulo' => 'TJBA · portal de certidões (comarcas)', 'provider' => 'tjba_certidoes',
                'config' => 'consultas.providers.tjba_certidoes.url', 'caminho' => '/api/comarca/', 'tipo' => 'json',
                'raiz' => 'lista', 'itens' => 'string', 'regex' => '/"Salvador"/'],
            'http_tjmt_processos' => ['rotulo' => 'TJMT · consulta processual (número zerado)', 'provider' => 'tjmt_consulta',
                'config' => 'consultas.providers.tjmt_consulta.url', 'caminho' => '/ProcessosJudiciais/v2', 'tipo' => 'json',
                'habilitado_config' => 'consultas.providers.tjmt_consulta.habilitado', 'user_agent' => $uaEproc,
                'query' => ['Skip' => 0, 'Take' => 1, 'numeroUnico' => '00000000000000000000'],
                'cabecalhos' => ['Origin' => 'https://consultaprocessual.tjmt.jus.br', 'Referer' => 'https://consultaprocessual.tjmt.jus.br/'],
                'campos_tipados' => ['pagina' => 'int', 'totalRegistros' => 'int'], 'valores' => ['totalRegistros' => 0]],
            'http_pge_sp' => ['rotulo' => 'PGE-SP · formulário da dívida ativa', 'provider' => 'pge_sp',
                'config' => 'consultas.providers.pge_sp.base_url', 'caminho' => '/sc/pages/consultas/consultarDebito.jsf',
                'form_id' => 'consultaDebitoForm', 'tipo' => 'formulario', 'user_agent' => $uaEproc,
                'campos' => ['javax.faces.ViewState', 'consultaDebitoForm:decLblTipoConsulta:opcoesPesquisa',
                    'consultaDebitoForm:decTxtTipoConsulta:cdaEtiqueta', 'consultaDebitoForm:modalSelecionarDebitoOpenedState'],
                'regex' => '/data-sitekey="/'],
        ];
        // A configuração do desafio comprova a porta da API sem documento e sem chamar o solver.
        foreach (['1g' => 'primeiro-grau', '2g' => 'segundo-grau'] as $grau => $caderno) {
            $portal = 'consultas.providers.pje_consulta_publica.portais.tjba.'.$caderno;
            $alvos['http_tjba_pje_'.$grau] = ['rotulo' => 'TJBA · PJe consulta pública '.$grau[0].'º grau',
                'provider' => 'pje_consulta_publica', 'slugs' => ['pje-consulta-publica/tjba/'.$caderno],
                'config' => $portal.'.url', 'ponto_egresso' => config($portal.'.ponto_egresso'),
                'caminho' => '/v1/captcha/configuracao', 'tipo' => 'json',
                'habilitado_config' => 'consultas.providers.tjba_pje.habilitado',
                'campos_tipados' => ['result.provedor' => 'string', 'result.chave' => 'string'],
                'regex' => '/"chave"\s*:\s*"[^"\s]+"/'];
        }
        $geo = GeoSampaProvider::camadasParaCanario();
        $camadas = [$geo['lote'] => ['rotulo' => 'GeoSampa · lote compartilhado', 'slugs' => array_keys($geo['fontes']),
            'campos' => ['ge_poligono', 'cd_setor_fiscal', 'cd_quadra_fiscal', 'cd_lote']]];
        foreach ($geo['fontes'] as $slug => $entradas) {
            foreach ($entradas as $entrada) {
                $camada = $entrada['camada'];
                $camadas[$camada]['rotulo'] = 'GeoSampa · '.$entrada['rotulo'];
                $camadas[$camada]['slugs'][] = $slug;
                $camadas[$camada]['campos'] = array_values(array_unique(array_merge($camadas[$camada]['campos'] ?? [],
                    [$entrada['geometria']], match ($entrada['filtro'] ?? '') {
                        'sql' => ['cd_setor_fiscal', 'cd_quadra_fiscal', 'cd_lote'],
                        'sql_lote_fiscal' => ['cd_setor_fiscal', 'cd_quadra_fiscal', 'cd_lote_fiscal'],
                        'sql_concatenado' => ['cd_sql_imovel_notificado'],
                        default => [],
                    })));
            }
        }
        foreach ($camadas as $camada => $spec) {
            $alvos['http_gs_'.substr(hash('sha256', $camada), 0, 12)] = $spec + [
                'provider' => 'geosampa', 'config' => 'consultas.providers.geosampa.base_url',
                'tipo' => 'wfs', 'camada' => $camada,
            ];
        }

        foreach (EndpointCgu::cases() as $endpoint) {
            // A consulta de benefício exige CPF ou NIS. A sonda de sanções só envia a página.
            if ($endpoint === EndpointCgu::GARANTIA_SAFRA) {
                continue;
            }

            $campos = match ($endpoint->familia()) {
                'ceis_cnep' => ['pessoa.cpfFormatado' => 'string', 'pessoa.cnpjFormatado' => 'string',
                    'tipoSancao.descricaoPortal' => 'string', 'orgaoSancionador.nome' => 'string'],
                'cepim' => ['pessoaJuridica.cnpjFormatado' => 'string', 'motivo' => 'string', 'convenio.codigo' => 'string'],
                'ceaf' => ['pessoa.cpfFormatado' => 'string', 'punicao.nomePunido' => 'string', 'tipoPunicao.descricao' => 'string'],
                'leniencia' => ['orgaoResponsavel' => 'string', 'situacaoAcordo' => 'string', 'sancoes' => 'array'],
            };
            $alvos['http_cgu_'.$endpoint->chaveFonte()] = ['rotulo' => 'CGU · '.$endpoint->chaveFonte(),
                'provider' => 'portal_transparencia', 'slugs' => [$endpoint->value],
                'config' => 'consultas.providers.portal_transparencia.base_url', 'caminho' => '/'.$endpoint->path(),
                'tipo' => 'cgu', 'campos_tipados' => $campos];
        }
        foreach (TribunalCnj::siglas() as $sigla) {
            $alias = strtolower($sigla);
            $alvos['http_datajud_'.$alias] = ['rotulo' => 'DataJud · '.$sigla,
                'provider' => 'datajud', 'config' => 'consultas.providers.datajud.base_url',
                'caminho' => '/api_publica_'.$alias.'/_search', 'tipo' => 'datajud', 'metodo' => 'POST'];
        }

        // Uma camada por servidor. Só Ibama e INDE alimentam a consulta por documento.
        foreach (['ibama_embargos', 'icmbio_embargos', 'prodes_legal_amz', 'funai_tis', 'incra_sigef', 'ibge_quilombolas', 'mapbiomas_credito'] as $id) {
            $camada = config('camadas_geo.'.$id);
            $alvo = [
                'rotulo' => $camada['rotulo'].' ('.$camada['servidor'].')',
                'provider' => 'geo_publico', 'config' => 'camadas_geo.'.$id.'.url',
                'tipo' => $camada['tipo'], 'camada' => $camada['camada'], 'campos' => $camada['campos'],
            ];
            $alvo['slugs'] = isset($camada['documento']) ? ['ambiental/documento', 'ambiental/mapa'] : ['ambiental/mapa'];
            if ($camada['tipo'] === 'arcgis') {
                // Um registro: desde 01/01/2027 o Ibama não lista `fields` em resposta vazia.
                $alvo['query'] = ['f' => 'json', 'where' => '1=1', 'outFields' => implode(',', $camada['campos']), 'returnGeometry' => 'false', 'resultRecordCount' => 1];
            } elseif ($camada['tipo'] === 'wms_ponto') {
                $alvo['query'] = LeitorWmsPonto::parametros($camada['camada'], -53.2, -11.5);
            }
            $alvos['http_geo_'.$camada['servidor']] = $alvo;
        }

        // Falha confirmada tira as fontes do alvo da venda (`PortaDeVenda`, decisão de 20/10/2026).
        // DataJud fica de fora: os 58 índices alimentam as mesmas fontes, e um índice ruim
        // derrubaria a consulta de todos os tribunais.
        foreach ($alvos as $id => $spec) {
            // A consulta ambiental precisa avaliar os achados das bases que responderam.
            $alvos[$id]['derruba_venda'] = $spec['tipo'] !== 'datajud' && $spec['provider'] !== 'geo_publico';
        }

        return $alvos;
    }

    /**
     * A execução de revenda/desligada não mantém expectativa artificial de relato próprio.
     *
     * O veredito só vale para a saída usada pelo produto. Alvos sem ponto próprio medem pela
     * saída direta. O PJe 2.x do TJBA e o TRF4 permitem também o ISP do produto. A saída residencial,
     * cobrada por GB, fica restrita à verificação manual.
     */
    public static function fontesPorAlvo(FonteRegistry $registry): array
    {
        $mapa = [];
        foreach (self::catalogo() as $id => $spec) {
            if (isset($spec['habilitado_config']) && ! config($spec['habilitado_config'], false)) {
                $mapa[$id] = [];

                continue;
            }
            $mapa[$id] = array_values(array_map(fn ($f) => $f->chave(), array_filter($registry->todas(),
                fn ($f) => $f->provider() === $spec['provider']
                    && (! isset($spec['slugs']) || in_array($f->slug(), $spec['slugs'], true))
                    && self::mesmoEgresso($f->chave(), $spec['ponto_egresso'] ?? null))));
        }

        return $mapa;
    }

    private static function mesmoEgresso(string $chave, ?string $pontoCanario): bool
    {
        $saida = Egresso::para($chave);

        return ! $saida->recusa() && ($saida->tipo === Saida::DIRETO
            || ($pontoCanario === $chave && $saida->tipo === 'isp'));
    }

    public function medir(array $spec): array
    {
        // `url` fixa só onde o provider não lê host de config (MPT): a porta é a mesma página dele.
        $base = rtrim((string) ($spec['url'] ?? config($spec['config'])), '/');
        if (! in_array(parse_url($base, PHP_URL_SCHEME), ['http', 'https'], true) || ! parse_url($base, PHP_URL_HOST)) {
            return ['estado' => 'CONFIGURACAO_INVALIDA', 'http' => 0];
        }
        $query = $spec['tipo'] === 'wfs' ? [
            'service' => 'WFS', 'version' => '2.0.0', 'request' => 'DescribeFeatureType',
            'typeName' => $spec['camada'], 'outputFormat' => 'application/json',
        ] : ($spec['tipo'] === 'cgu' ? ['pagina' => 1] : ($spec['query'] ?? []));
        $credencial = in_array($spec['tipo'], ['cgu', 'datajud'], true);
        $chave = $credencial ? trim((string) config('consultas.providers.'.$spec['provider'].'.api_key')) : '';
        if ($credencial && ($chave === '' || parse_url($base, PHP_URL_SCHEME) !== 'https')) {
            return ['estado' => 'CONFIGURACAO_INVALIDA', 'http' => 0];
        }
        try {
            $timeout = $spec['tipo'] === 'datajud'
                ? min(45, max(5, (int) config('consultas.providers.datajud.timeout', 30))) : 15;
            $fim = microtime(true) + $timeout;
            $http = Http::connectTimeout(5)->timeout($timeout)
                // `user_agent`, nunca `cabecalhos`: `withHeaders` soma ao UA e manda os dois (Cloudflare 403).
                ->withUserAgent($spec['user_agent'] ?? 'Mozilla/5.0')
                ->withOptions(['allow_redirects' => false, 'stream' => true, 'read_timeout' => 5]);
            if ($spec['tipo'] === 'wms_ponto'
                && parse_url($base, PHP_URL_HOST) === 'geoserver.funai.gov.br'
                && ($bundle = CadeiaIncompleta::bundle('funai')) !== null) {
                $http->withOptions(['verify' => $bundle]);
            }
            if (isset($spec['ponto_egresso'])) {
                $saida = Egresso::para($spec['ponto_egresso']);
                if ($saida->recusa() || ! in_array($saida->tipo, [Saida::DIRETO, 'isp'], true)) {
                    return ['estado' => 'CONFIGURACAO_INVALIDA', 'http' => 0];
                }
                $http = $saida->aplicar($http);
            }
            if ($spec['ipv4'] ?? false) {
                $http = $http->withOptions(['force_ip_resolve' => 'v4']);
            }
            if ($credencial) {
                $http = $http->acceptJson()->withHeaders($spec['tipo'] === 'datajud'
                    ? ['Authorization' => 'APIKey '.$chave] : ['chave-api-dados' => $chave]);
            }
            if ($spec['tipo'] === 'json') {
                $http = $http->acceptJson();
            }
            $http = $http->withHeaders($spec['cabecalhos'] ?? []);
            $url = $base.($spec['caminho'] ?? '');
            if (isset($spec['preparar_caminho'])) {
                // Jar efêmero do próprio canário. Não lê/regrava a sessão de consultas ou navegador.
                $http = $http->withOptions(['cookies' => new \GuzzleHttp\Cookie\CookieJar])
                    ->withHeaders(['Referer' => $url]);
                $entrada = $http->get($base.$spec['preparar_caminho']);
                if (! in_array($entrada->status(), $spec['preparar_http'] ?? [200], true)) {
                    return self::interpretar($spec, $entrada->status(), '');
                }
                $entrada->toPsrResponse()->getBody()->close();
                if (microtime(true) >= $fim) {
                    return ['estado' => 'ERRO_REDE', 'http' => 0];
                }
                $http = $http->timeout(max(1, $fim - microtime(true)));
            }
            $resposta = $spec['tipo'] === 'datajud'
                ? $http->post($url, ['size' => 0, 'query' => ['match_none' => (object) []]])
                : $http->get($url, $query);
            $stream = $resposta->toPsrResponse()->getBody();
            if ($stream->isSeekable()) {
                $stream->rewind();
            }
            $corpo = '';
            while (! $stream->eof() && strlen($corpo) <= 262144) {
                if (microtime(true) > $fim) {
                    return ['estado' => 'ERRO_REDE', 'http' => $resposta->status()];
                }
                try {
                    $trecho = $stream->read(min(16384, 262145 - strlen($corpo)));
                } catch (\RuntimeException) {
                    // Origem que entrega a página e prende a conexão aberta (TRF1, 2026-10-16): o que
                    // chegou só aprova se provar o contrato inteiro; corte antes disso é rede.
                    $lido = self::interpretar($spec, $resposta->status(), $corpo);

                    return $lido['estado'] === 'VIVO' ? $lido : ['estado' => 'ERRO_REDE', 'http' => $resposta->status()];
                }
                if ($trecho === '') {
                    break;
                }
                $corpo .= $trecho;
            }

            return self::interpretar($spec, $resposta->status(), $corpo);
        } catch (\Illuminate\Http\Client\ConnectionException) {
            return ['estado' => 'ERRO_REDE', 'http' => 0];
        } catch (\Throwable) {
            return ['estado' => 'INDEFINIDO', 'http' => 0];
        }
    }

    public static function interpretar(array $spec, int $http, string $corpo): array
    {
        $base = ['http' => $http];
        if ($http === 401 || ($spec['tipo'] === 'datajud' && $http === 403)) {
            return $base + ['estado' => 'AUTENTICACAO_RECUSADA'];
        }
        if (in_array($http, [202, 403, 429], true)) {
            return $base + ['estado' => 'BLOQUEADO'];
        }
        if ($http !== ($spec['http_esperado'] ?? 200)) {
            return $base + ['estado' => $http >= 500 || $http === 0 ? 'ERRO_REDE' : 'CONTRATO_ALTERADO'];
        }
        if ($http === 204) {
            // Rota que responde "nada" ao filtro sem correspondência; rota sumida seria 404.
            return $base + ['estado' => trim($corpo) === '' ? 'VIVO' : 'CONTRATO_ALTERADO'];
        }
        if (strlen($corpo) > 262144 || trim($corpo) === '') {
            return $base + ['estado' => 'CONTRATO_ALTERADO'];
        }
        if ($spec['tipo'] === 'datajud') {
            $dados = json_decode($corpo);
            if (($dados->timed_out ?? null) === true
                || (is_int($dados->_shards->failed ?? null) && $dados->_shards->failed > 0)) {
                return $base + ['estado' => 'ERRO_REDE']; // falha declarada da busca, não mudança de schema
            }
            $aprovado = $dados instanceof \stdClass && ! property_exists($dados, 'error')
                && ($dados->timed_out ?? null) === false && ($dados->_shards->failed ?? null) === 0
                && ($dados->hits->hits ?? null) === [] && ($dados->hits->total->value ?? null) === 0
                && ($dados->hits->total->relation ?? null) === 'eq';

            return $base + ['estado' => $aprovado ? 'VIVO' : 'CONTRATO_ALTERADO'];
        }
        if ($spec['tipo'] === 'cgu') {
            $dados = json_decode($corpo);
            // Sem filtro: [] global não prova o schema de uma base conhecida como não vazia.
            if (! is_array($dados) || $dados === []) {
                return $base + ['estado' => 'CONTRATO_ALTERADO'];
            }
            foreach ($dados as $item) {
                if (! ($item instanceof \stdClass)) {
                    return $base + ['estado' => 'CONTRATO_ALTERADO'];
                }
                foreach ($spec['campos_tipados'] as $campo => $tipo) {
                    if (get_debug_type(data_get($item, $campo)) !== $tipo) {
                        return $base + ['estado' => 'CONTRATO_ALTERADO'];
                    }
                }
            }

            return $base + ['estado' => 'VIVO'];
        }
        if ($spec['tipo'] === 'json') {
            // API sem documento (20/10/2026). `lista_vazia`: filtro sem correspondência devolve `[]`;
            // lista cheia é filtro ignorado. Objeto: campos tipados, valores fixos e `regex` no corpo.
            $dados = json_decode($corpo);
            if (isset($spec['regex']) && preg_match($spec['regex'], $corpo) !== 1) {
                return $base + ['estado' => 'CONTRATO_ALTERADO'];
            }
            if (($spec['raiz'] ?? 'objeto') === 'lista_vazia') {
                return $base + ['estado' => $dados === [] ? 'VIVO' : 'CONTRATO_ALTERADO'];
            }
            if (($spec['raiz'] ?? 'objeto') === 'lista') {
                // Lista de apoio da tela (ex.: comarcas): não vazia, e só do tipo esperado.
                $ok = is_array($dados) && $dados !== [] && array_is_list($dados)
                    && array_filter($dados, fn ($item) => get_debug_type($item) !== ($spec['itens'] ?? get_debug_type($item))) === [];

                return $base + ['estado' => $ok ? 'VIVO' : 'CONTRATO_ALTERADO'];
            }
            if (! ($dados instanceof \stdClass)) {
                return $base + ['estado' => 'CONTRATO_ALTERADO'];
            }
            foreach ($spec['campos_tipados'] ?? [] as $campo => $tipo) {
                if (get_debug_type(data_get($dados, $campo)) !== $tipo) {
                    return $base + ['estado' => 'CONTRATO_ALTERADO'];
                }
            }
            foreach ($spec['valores'] ?? [] as $campo => $valor) {
                if (data_get($dados, $campo) !== $valor) {
                    return $base + ['estado' => 'CONTRATO_ALTERADO'];
                }
            }

            return $base + ['estado' => 'VIVO'];
        }
        if ($spec['tipo'] === 'arcgis') {
            $dados = json_decode($corpo);
            $campos = is_array($dados->fields ?? null) ? array_column($dados->fields, 'name') : [];
            if (isset($dados->error) || ! is_array($dados->features ?? null) || ! isset($dados->features[0]->attributes)) {
                return $base + ['estado' => 'CONTRATO_ALTERADO'];
            }
        } elseif ($spec['tipo'] === 'wms_ponto') {
            $dados = json_decode($corpo);
            $feicao = $dados->features[0] ?? null;
            if (($dados->type ?? null) !== 'FeatureCollection' || ! isset($feicao->id, $feicao->geometry->coordinates)) {
                return $base + ['estado' => 'CONTRATO_ALTERADO'];
            }
            $campos = array_keys((array) ($feicao->properties ?? []));
        } elseif ($spec['tipo'] === 'wfs') {
            $dados = json_decode($corpo, true);
            $tipos = is_array($dados['featureTypes'] ?? null) ? $dados['featureTypes'] : [];
            $tipo = count($tipos) === 1 && is_array($tipos[0] ?? null) ? $tipos[0] : [];
            $campos = array_column(is_array($tipo['properties'] ?? null) ? $tipo['properties'] : [], 'name');
            $nome = explode(':', $spec['camada'], 2)[1] ?? $spec['camada'];
            if (($tipo['typeName'] ?? null) !== $nome) {
                return $base + ['estado' => 'CONTRATO_ALTERADO'];
            }
        } else {
            $doc = new \DOMDocument;
            $anterior = libxml_use_internal_errors(true);
            try {
                $doc->loadHTML($corpo, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
                if (isset($spec['regex']) && preg_match($spec['regex'], $corpo) !== 1) {
                    return $base + ['estado' => 'CONTRATO_ALTERADO'];
                }
                if (isset($spec['form_id'])) {
                    $forms = array_map(fn ($f) => $f->getAttribute('id'), iterator_to_array($doc->getElementsByTagName('form')));
                    if (! in_array($spec['form_id'], $forms, true)) {
                        return $base + ['estado' => 'CONTRATO_ALTERADO'];
                    }
                }
                $campos = [];
                foreach ((new \DOMXPath($doc))->query('//input[@name]|//select[@name]|//textarea[@name]') as $campo) {
                    $campos[] = $campo->getAttribute('name');
                    $rotulos = $spec['opcoes_rotulos'][$campo->getAttribute('name')] ?? [];
                    if ($rotulos !== []) {
                        $encontradas = [];
                        foreach ($campo->getElementsByTagName('option') as $opcao) {
                            if (trim($opcao->getAttribute('value')) !== '') {
                                $encontradas[] = trim($opcao->textContent);
                            }
                        }
                        if (array_diff($rotulos, $encontradas) !== []) {
                            return $base + ['estado' => 'CONTRATO_ALTERADO'];
                        }
                    }
                    $exigidas = $spec['opcoes'][$campo->getAttribute('name')] ?? [];
                    if ($exigidas !== []) {
                        $opcoes = [];
                        foreach ($campo->getElementsByTagName('option') as $opcao) {
                            $opcoes[] = $opcao->getAttribute('value');
                        }
                        if (array_diff($exigidas, $opcoes) !== []) {
                            return $base + ['estado' => 'CONTRATO_ALTERADO'];
                        }
                    }
                }
            } finally {
                libxml_clear_errors();
                libxml_use_internal_errors($anterior);
            }
        }

        return $base + ['estado' => array_diff($spec['campos'], $campos) === [] ? 'VIVO' : 'CONTRATO_ALTERADO'];
    }
}
