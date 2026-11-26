<?php

namespace Database\Seeders;

use App\Models\ConsultaPauta;
use App\Models\ConsultaPergunta;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Curadoria da fase 2 do catálogo por pergunta: perguntas de §4 e pautas de §6 de
 * docs/plataforma/camada-consultas/perguntas-fase-2-curadoria.md, copiadas literalmente.
 *
 * firstOrCreate por `chave`: rodar de novo NUNCA sobrescreve edição feita no admin. Pautas só
 * ganham itens só se estiverem vazias.
 *
 * `padrao` nunca inclui fonte que não esteja disponível (princípio 7 da curadoria, estendido em
 * 10/11/2026): `fora_do_padrao` lista essas fontes; quando uma voltar, a tela admin a remarca. Perguntas de tribunal (processos_{uf}, certidoes_{uf}_civel) são
 * derivadas e não têm linha aqui; as pautas as citam pelo token {uf}.
 */
class ConsultaPerguntaSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->perguntas() as $i => $p) {
            ConsultaPergunta::firstOrCreate(['chave' => $p['chave']], [
                'rotulo' => $p['rotulo'],
                'texto' => $p['texto'],
                'eixo' => $p['eixo'],
                'tipo_pessoa' => $p['tipo_pessoa'] ?? null,
                'uf' => $p['uf'] ?? null,
                'fontes' => $p['fontes'],
                'padrao' => $p['padrao'] ?? array_values(array_diff($p['fontes'], $p['fora_do_padrao'] ?? [])),
                'cobertura' => $p['cobertura'] ?? 'nacional',
                'resposta' => $p['resposta'] ?? null,
                // `ordem` explícita encaixa pergunta nova entre as gravadas sem empatar com nenhuma.
                'ordem' => $p['ordem'] ?? ($i + 1) * 10,
                'ativo' => true,
            ]);
        }

        foreach ($this->pautas() as $i => $p) {
            $pauta = ConsultaPauta::firstOrCreate(['chave' => $p['chave']], [
                'rotulo' => $p['rotulo'],
                'texto' => $p['texto'],
                'tipo_pessoa' => $p['tipo_pessoa'] ?? null,
                'ordem' => ($i + 1) * 10,
                'ativo' => true,
            ]);

            // Itens só entram em pauta VAZIA: não reordena nem corrige pauta já editada (o editor é
            // a tela admin). A transação evita que uma falha deixe a pauta pela metade; o
            // doesntExist() recupera a pauta que já ficou vazia em algum ambiente.
            DB::transaction(function () use ($pauta, $p) {
                if ($pauta->perguntas()->doesntExist()) {
                    foreach ($p['perguntas'] as $j => $chave) {
                        $pauta->perguntas()->create(['pergunta_chave' => $chave, 'ordem' => ($j + 1) * 10]);
                    }
                }
            });
        }
    }

    /** @return array<int, array<string, mixed>> */
    private function perguntas(): array
    {
        return [
            // A. Quem é, onde está
            ['chave' => 'quem_e', 'rotulo' => 'Quem é', 'eixo' => 'identidade', 'texto' => 'Quem é esta pessoa/empresa?',
                'fontes' => ['cadastro_pf', 'cadastro', 'cadastro_quod', 'investigativa_cpf', 'participacao_societaria', 'renda_presumida']],
            ['chave' => 'achar_cpf', 'rotulo' => 'Achar o CPF', 'eixo' => 'identidade', 'tipo_pessoa' => 'PF', 'texto' => 'Qual o CPF desta pessoa, a partir do nome?',
                'fontes' => ['busca_cpf_por_nome']],
            ['chave' => 'onde_esta', 'rotulo' => 'Onde está', 'eixo' => 'identidade', 'texto' => 'Onde mora, com quem se relaciona e como falar com ela?',
                'fontes' => ['investigativa_cpf', 'titular_telefone', 'titular_email', 'pesquisa_previa_bens'],
                'padrao' => ['investigativa_cpf', 'titular_telefone', 'titular_email']],
            // Conversa 46 (25/11/2026): "e-mails da BD de Juiz de Fora". O contato que existe em fonte
            // oficial para empresa é o declarado à Receita no CNPJ; contato de setor, não (ver G).
            ['chave' => 'contato_da_empresa', 'rotulo' => 'Contato da empresa', 'eixo' => 'identidade', 'tipo_pessoa' => 'PJ', 'ordem' => 35,
                'texto' => 'Qual o e-mail e o telefone que a empresa declarou à Receita?', 'fontes' => ['cadastro']],
            ['chave' => 'esta_vivo', 'rotulo' => 'Está vivo', 'eixo' => 'identidade', 'tipo_pessoa' => 'PF', 'texto' => 'Esta pessoa faleceu?',
                'fontes' => ['cadastro_pf', 'obito_registro', 'certidao_obito']],
            ['chave' => 'ficha_criminal', 'rotulo' => 'Ficha criminal', 'eixo' => 'identidade', 'tipo_pessoa' => 'PF', 'texto' => 'Tem antecedentes criminais ou mandado de prisão em aberto?',
                'fontes' => ['antecedentes_pf', 'mandado_prisao', 'antecedentes_sp'], 'fora_do_padrao' => ['antecedentes_sp']],

            // B. Dinheiro
            ['chave' => 'como_paga', 'rotulo' => 'Como paga', 'eixo' => 'dinheiro', 'texto' => 'Paga em dia? Qual o score e há negativação?',
                'fontes' => ['credito_score_pf', 'credito_score_pj', 'cadastro_quod']],
            ['chave' => 'capacidade_de_pagar', 'rotulo' => 'Capacidade de pagar', 'eixo' => 'dinheiro', 'texto' => 'Esta pessoa tem como pagar?',
                'fontes' => ['renda_presumida', 'credito_score_pf', 'pesquisa_previa_bens', 'spu_dados_imoveis', 'participacao_societaria'],
                'padrao' => ['renda_presumida', 'credito_score_pf', 'spu_dados_imoveis', 'participacao_societaria']],
            ['chave' => 'protestos', 'rotulo' => 'Protestos', 'eixo' => 'dinheiro', 'texto' => 'Há títulos protestados no nome?',
                'fontes' => ['protestos_resumo', 'protestos', 'cenprot_sp_protestos'],
                'padrao' => ['protestos_resumo']], // cenprot_sp_protestos está indisponível; protestos é o aprofundamento
            ['chave' => 'deve_ao_poder_publico', 'rotulo' => 'Deve ao poder público', 'eixo' => 'dinheiro', 'texto' => 'Deve à União ou está em dívida ativa federal?',
                'fontes' => ['pgfn_devedores', 'cadin_nacional', 'cnd_federal', 'cndt', 'crf_fgts']],
            ['chave' => 'cnd_estadual_municipal', 'rotulo' => 'Regular com estado e município', 'eixo' => 'dinheiro', 'texto' => 'Está regular com o estado e o município?',
                'fontes' => ['cnd_estadual', 'cnd_municipal'], 'cobertura' => 'por_uf'],
            ['chave' => 'deve_em_sp', 'rotulo' => 'Dívidas em SP', 'eixo' => 'dinheiro', 'uf' => 'SP', 'texto' => 'Há dívida ativa, CADIN ou multa em São Paulo?',
                'fontes' => ['pge_sp_divida_ativa', 'pge_sp_cndt', 'sefaz_sp_cadin', 'pref_sp_cadin', 'pref_sp_multas_unai'], 'cobertura' => 'por_uf'],
            ['chave' => 'deve_em_mg', 'rotulo' => 'Dívidas em MG', 'eixo' => 'dinheiro', 'uf' => 'MG', 'texto' => 'Há dívida ativa ou CADIN em Minas?',
                'fontes' => ['sefaz_mg_cadin', 'sefaz_mg_protesto'], 'cobertura' => 'por_uf'],
            ['chave' => 'passivo_trabalhista', 'rotulo' => 'Passivo trabalhista', 'eixo' => 'dinheiro', 'texto' => 'Há passivo trabalhista ou trabalho escravo?',
                'fontes' => ['cndt', 'sit_trabalho_escravo', 'mte_certidao_debitos'], 'fora_do_padrao' => ['mte_certidao_debitos']],

            // C. O que tem no nome
            ['chave' => 'empresas_do_socio', 'rotulo' => 'Empresas do sócio', 'eixo' => 'patrimonio', 'tipo_pessoa' => 'PF', 'texto' => 'De quais empresas esta pessoa é sócia?',
                'fontes' => ['participacao_societaria', 'jucesp_nire_socio']],
            ['chave' => 'socios_da_empresa', 'rotulo' => 'Sócios da empresa', 'eixo' => 'patrimonio', 'tipo_pessoa' => 'PJ', 'texto' => 'Quem são os sócios desta empresa?',
                'fontes' => ['cadastro', 'jucesp_completa']],
            ['chave' => 'vida_da_empresa', 'rotulo' => 'Vida da empresa', 'eixo' => 'patrimonio', 'tipo_pessoa' => 'PJ', 'uf' => 'SP', 'texto' => 'Qual o histórico societário, e quem assinou o quê?',
                'fontes' => ['jucesp_completa', 'jucesp_simplificada', 'jucesp_documentos', 'jucesp_documento'], 'cobertura' => 'por_uf'],
            ['chave' => 'cadastro_fiscal_empresa', 'rotulo' => 'Cadastro fiscal da empresa', 'eixo' => 'patrimonio', 'tipo_pessoa' => 'PJ', 'texto' => 'A empresa está ativa e com as inscrições em ordem?',
                'fontes' => ['cadastro', 'sintegra', 'pref_sp_ccm', 'jucesp_simplificada']],
            ['chave' => 'imoveis_no_nome', 'rotulo' => 'Imóveis no nome', 'eixo' => 'patrimonio', 'texto' => 'Quais imóveis estão registrados no nome?',
                'fontes' => ['pesquisa_previa_bens', 'spu_dados_imoveis', 'investigativa_cpf'],
                'padrao' => ['spu_dados_imoveis', 'investigativa_cpf'], 'cobertura' => 'por_uf'],
            ['chave' => 'veiculos_no_nome', 'rotulo' => 'Veículos no nome', 'eixo' => 'patrimonio', 'texto' => 'Há veículos no nome desta pessoa?',
                'fontes' => ['historico_veicular'], 'padrao' => [], 'cobertura' => 'sem_entrega',
                'resposta' => 'Hoje só pela placa (confirmação veicular); a busca por nome ou CPF está em manutenção.'],
            ['chave' => 'de_quem_e_a_placa', 'rotulo' => 'De quem é a placa', 'eixo' => 'patrimonio', 'texto' => 'De quem é este veículo?',
                'fontes' => ['confirmacao_veicular']],
            ['chave' => 'marcas', 'rotulo' => 'Marcas', 'eixo' => 'patrimonio', 'texto' => 'Há marcas registradas no nome?',
                'fontes' => ['inpi_marcas_titular'], 'padrao' => [], 'cobertura' => 'sem_entrega',
                'resposta' => 'A consulta de marcas por titular está indisponível no momento.'],
            ['chave' => 'dinheiro_esquecido', 'rotulo' => 'Dinheiro esquecido', 'eixo' => 'patrimonio', 'texto' => 'Há valores a receber em bancos no nome?',
                'fontes' => ['bcb_valores_receber']],

            // D. Um imóvel específico
            ['chave' => 'ler_matricula', 'rotulo' => 'Ler a matrícula', 'eixo' => 'imovel', 'texto' => 'O que diz a matrícula deste imóvel?',
                'fontes' => ['registradores_matricula', 'registradores_certidao', 'spu_certidao_imoveis']],
            ['chave' => 'imovel_quanto_vale', 'rotulo' => 'Quanto vale o imóvel', 'eixo' => 'imovel', 'uf' => 'SP', 'texto' => 'Quanto vale este imóvel para a prefeitura?',
                'fontes' => ['pref_sp_valor_referencia'], 'cobertura' => 'por_uf'],
            ['chave' => 'imovel_sp_restricoes', 'rotulo' => 'Restrições do imóvel em SP', 'eixo' => 'imovel', 'uf' => 'SP', 'texto' => 'Este imóvel em SP tem restrição urbanística?',
                'fontes' => ['geosampa_tombamento', 'geosampa_desapropriacao', 'geosampa_melhoramento_viario', 'geosampa_metro_cptm', 'geosampa_geotecnico', 'geosampa_imovel_notificado'], 'cobertura' => 'por_uf'],
            ['chave' => 'imovel_rural', 'rotulo' => 'Imóvel rural', 'eixo' => 'imovel', 'texto' => 'Este imóvel rural está regular no CAR e no cadastro de terras?',
                'fontes' => ['car_imovel', 'car_demonstrativo', 'cafir_imovel', 'sncr_ccir', 'sigef_parcelas'], 'fora_do_padrao' => ['sigef_parcelas']],
            ['chave' => 'obra_regular', 'rotulo' => 'Obra regular', 'eixo' => 'imovel', 'texto' => 'A obra está regular no CNO?',
                'fontes' => ['cnd_obra'], 'padrao' => [], 'cobertura' => 'sem_entrega',
                'resposta' => 'A consulta de obra no CNO está em manutenção.'],

            // E. Ambiental
            ['chave' => 'passivo_ambiental_do_alvo', 'rotulo' => 'Passivo ambiental do alvo', 'eixo' => 'ambiental', 'texto' => 'Há autuação, embargo ou débito ambiental contra ele?',
                'fontes' => ['ibama_embargos', 'ibama_debitos', 'ibama_regularidade', 'ibama_autuacoes', 'cetesb_cnd', 'svma_certidao_ambiental', 'certidao_florestal_mg', 'siam_processos']],
            ['chave' => 'restricao_ambiental_do_imovel', 'rotulo' => 'Restrição ambiental do imóvel', 'eixo' => 'ambiental', 'uf' => 'SP', 'texto' => 'O terreno tem passivo ou restrição ambiental?',
                'fontes' => ['cetesb_areas_contaminadas', 'geosampa_areas_contaminadas', 'geosampa_tca', 'geosampa_vegetacao_significativa'],
                'fora_do_padrao' => ['geosampa_areas_contaminadas', 'geosampa_tca', 'geosampa_vegetacao_significativa'], 'cobertura' => 'por_uf'],

            // F. Justiça e reputação (as de tribunal e as compostas já escritas vivem na fase 1)
            ['chave' => 'agente_publico', 'rotulo' => 'Agente público', 'eixo' => 'reputacao', 'tipo_pessoa' => 'PF', 'texto' => 'É ou foi servidor público, e foi punido?',
                'fontes' => ['ceaf', 'cgu_cnc_agente_publico']],
            ['chave' => 'falencia', 'rotulo' => 'Falência', 'eixo' => 'reputacao', 'texto' => 'Está em recuperação judicial ou falência?',
                'fontes' => ['falencias'], 'fora_do_padrao' => ['falencias'], 'cobertura' => 'por_uf'], // + as certidao_*_falencia do tribunal, derivadas

            // G. Autoconsciência (§5 da curadoria): o que NÃO entregamos. Sem fonte, sem padrão; a `resposta` é o que o assistente diz.
            ['chave' => 'serasa_spc', 'rotulo' => 'Serasa, SPC, Boa Vista', 'eixo' => 'dinheiro', 'texto' => 'Consultam Serasa, SPC ou Boa Vista?',
                'fontes' => [], 'padrao' => [], 'cobertura' => 'fora_do_catalogo',
                'resposta' => 'Score e negativação vêm da Quod; não consultamos Serasa nem SPC.'],
            ['chave' => 'conta_bancaria', 'rotulo' => 'Conta bancária, saldo, extrato', 'eixo' => 'dinheiro', 'texto' => 'Dá para ver conta bancária, saldo ou extrato?',
                'fontes' => [], 'padrao' => [], 'cobertura' => 'fora_do_catalogo',
                'resposta' => 'Conta bancária, saldo e extrato não existem por via oficial consultável, então não conseguimos obter essa informação.'],
            ['chave' => 'divida_condominio_aluguel', 'rotulo' => 'Dívida de condomínio ou aluguel atrasado', 'eixo' => 'dinheiro', 'texto' => 'Deve condomínio ou aluguel atrasado?',
                'fontes' => [], 'padrao' => [], 'cobertura' => 'fora_do_catalogo',
                'resposta' => 'Não há base pública; só aparece se virou processo.'],
            ['chave' => 'imoveis_todos_estados', 'rotulo' => 'Imóveis em todos os estados de uma vez', 'eixo' => 'patrimonio', 'texto' => 'Quais imóveis tem em todos os estados de uma vez?',
                'fontes' => [], 'padrao' => [], 'cobertura' => 'fora_do_catalogo',
                'resposta' => 'É estado por estado, cada um com seu emolumento.'],
            ['chave' => 'processo_segredo_justica', 'rotulo' => 'Processo em segredo de justiça', 'eixo' => 'reputacao', 'texto' => 'Há processo em segredo de justiça?',
                'fontes' => [], 'padrao' => [], 'cobertura' => 'fora_do_catalogo',
                'resposta' => 'A origem não publica; ausência não prova inexistência.'],
            ['chave' => 'inss_beneficio', 'rotulo' => 'INSS, benefício, CadÚnico', 'eixo' => 'dinheiro', 'texto' => 'Recebe benefício do INSS ou está no CadÚnico?',
                'fontes' => [], 'padrao' => [], 'cobertura' => 'fora_do_catalogo',
                'resposta' => 'Benefício do INSS e CadÚnico ainda não estão integrados ao sistema, então não conseguimos consultar.'],
            ['chave' => 'junta_fora_sp', 'rotulo' => 'Junta comercial fora de SP', 'eixo' => 'patrimonio', 'texto' => 'Qual o histórico societário em outra junta comercial?',
                'fontes' => [], 'padrao' => [], 'cobertura' => 'fora_do_catalogo',
                'resposta' => 'Histórico societário hoje só em São Paulo.'],
            ['chave' => 'certidao_casamento_nascimento', 'rotulo' => 'Certidão de casamento ou nascimento', 'eixo' => 'identidade', 'texto' => 'Dá para pedir certidão de casamento ou nascimento?',
                'fontes' => [], 'padrao' => [], 'cobertura' => 'fora_do_catalogo',
                'resposta' => 'Registro civil hoje só óbito.'],
            ['chave' => 'antecedentes_estaduais', 'rotulo' => 'Antecedentes estaduais', 'eixo' => 'identidade', 'texto' => 'Tem antecedentes criminais estaduais?',
                'fontes' => [], 'padrao' => [], 'cobertura' => 'fora_do_catalogo',
                'resposta' => 'Federal (PF) entrega; estadual, não.'],
            ['chave' => 'bens_exterior', 'rotulo' => 'Bens no exterior', 'eixo' => 'patrimonio', 'texto' => 'Tem bens no exterior?',
                'fontes' => [], 'padrao' => [], 'cobertura' => 'fora_do_catalogo',
                'resposta' => 'É vazamento jornalístico, não registro oficial.'],
            ['chave' => 'cnd_municipal_qualquer_cidade', 'rotulo' => 'CND municipal de qualquer cidade', 'eixo' => 'dinheiro', 'texto' => 'Dá para emitir CND municipal de qualquer cidade?',
                'fontes' => [], 'padrao' => [], 'cobertura' => 'fora_do_catalogo',
                'resposta' => 'A CND municipal depende da cidade: só emitimos nos municípios integrados, então confira se a cidade está atendida antes de contar com a certidão.'],
            ['chave' => 'contato_por_setor', 'rotulo' => 'Contato de funcionário ou setor', 'eixo' => 'identidade', 'tipo_pessoa' => 'PJ',
                'texto' => 'Dá para ter e-mail ou telefone de um funcionário ou de um setor (TI, compras, produção)?',
                'fontes' => [], 'padrao' => [], 'cobertura' => 'fora_do_catalogo',
                'resposta' => 'Contato de funcionário ou de setor não existe em fonte oficial; o cadastro do CNPJ traz o e-mail e o telefone que a empresa declarou à Receita.'],
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function pautas(): array
    {
        return [
            ['chave' => 'socio_futuro', 'rotulo' => 'Futuro sócio', 'texto' => 'Avaliar quem vai entrar na sociedade.',
                // Bloco judicial NACIONAL (10/11/2026, pedido do Felipe): sem ele, antes de o cliente dizer o
                // estado o roteiro não trazia nenhuma busca judicial, e criminal não entrava nem depois.
                'perguntas' => ['quem_e', 'onde_esta', 'empresas_do_socio', 'imoveis_no_nome', 'como_paga', 'capacidade_de_pagar', 'protestos', 'deve_ao_poder_publico', 'ficha_criminal', 'certidoes_trf_geral', 'certidoes_trf_criminal', 'certidoes_stj_geral', 'certidoes_trt_trabalhista', 'certidoes_{uf}_civel', 'certidoes_{uf}_criminal', 'processos_{uf}', 'processos_administrativos', 'sancoes_impedimentos']],
            ['chave' => 'execucao', 'rotulo' => 'Execução / parte contrária', 'texto' => 'Achar bens e capacidade da parte contrária.',
                'perguntas' => ['imoveis_no_nome', 'veiculos_no_nome', 'dinheiro_esquecido', 'empresas_do_socio', 'protestos', 'deve_ao_poder_publico', 'falencia', 'processos_{uf}']],
            ['chave' => 'locatario', 'rotulo' => 'Locatário', 'texto' => 'Avaliar quem vai alugar o imóvel.',
                'perguntas' => ['quem_e', 'como_paga', 'capacidade_de_pagar', 'protestos', 'deve_ao_poder_publico', 'certidoes_{uf}_civel', 'processos_{uf}']],
            ['chave' => 'vendedor_imovel', 'rotulo' => 'Vendedor de imóvel', 'texto' => 'Conferir quem vende e o imóvel.',
                'perguntas' => ['quem_e', 'ler_matricula', 'imoveis_no_nome', 'deve_ao_poder_publico', 'protestos', 'falencia', 'imovel_sp_restricoes', 'certidoes_{uf}_civel', 'processos_{uf}']],
            ['chave' => 'fornecedor_licitacao', 'rotulo' => 'Fornecedor / licitação', 'texto' => 'Habilitar ou avaliar um fornecedor.', 'tipo_pessoa' => 'PJ',
                'perguntas' => ['cadastro_fiscal_empresa', 'deve_ao_poder_publico', 'cnd_estadual_municipal', 'passivo_trabalhista', 'sancoes_impedimentos', 'risco_internacional', 'falencia', 'processos_{uf}']],
            ['chave' => 'imovel_rural', 'rotulo' => 'Imóvel rural', 'texto' => 'Conferir a regularidade de um imóvel rural.',
                'perguntas' => ['imovel_rural', 'ler_matricula', 'passivo_ambiental_do_alvo', 'imoveis_no_nome']],
            ['chave' => 'localizar_pessoa', 'rotulo' => 'Localizar pessoa', 'texto' => 'Achar uma pessoa e onde ela está.', 'tipo_pessoa' => 'PF',
                'perguntas' => ['achar_cpf', 'onde_esta', 'esta_vivo', 'imoveis_no_nome']],
            // 10/11/2026, pedido do Felipe: busca de processos é capacidade CENTRAL e serve a muita demanda.
            // "Fulano tem processo?" era a pergunta mais comum sem pauta — caía no catálogo por grupo.
            // O tribunal do estado vem primeiro: é ele que responde, e é por ele que se pergunta a UF.
            ['chave' => 'processos_do_alvo', 'rotulo' => 'Processos e ações contra alguém', 'texto' => 'Saber se uma pessoa ou empresa tem processo, em que tribunal e em que grau.',
                'perguntas' => ['processos_{uf}', 'certidoes_{uf}_civel', 'certidoes_{uf}_criminal', 'certidoes_trf_geral', 'certidoes_trf_criminal', 'certidoes_stj_geral', 'certidoes_trt_trabalhista', 'ficha_criminal', 'processos_administrativos', 'falencia']],
            // Conversa 46 (25/11/2026): pedido de contato de empresa caía em `localizar_pessoa`, que é só de PF.
            ['chave' => 'contato_empresa', 'rotulo' => 'Contato da empresa', 'texto' => 'Achar o e-mail, o telefone e quem responde por uma empresa.', 'tipo_pessoa' => 'PJ',
                'perguntas' => ['contato_da_empresa', 'socios_da_empresa', 'contato_por_setor']],
        ];
    }
}
