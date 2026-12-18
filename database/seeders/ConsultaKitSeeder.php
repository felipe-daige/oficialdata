<?php

namespace Database\Seeders;

use App\Models\ConsultaKit;
use Illuminate\Database\Seeder;

/**
 * Kits iniciais da consulta avulsa por fontes (vertical advocacia, fase 3).
 * firstOrCreate por slug: rodar de novo NUNCA sobrescreve edição feita no admin
 * (mesma regra de merge cirúrgico dos planos — prod não é reseedado).
 *
 * Só fontes single-call implementadas; TJs 2 etapas entram nos kits quando a fase 4 landar.
 */
class ConsultaKitSeeder extends Seeder
{
    public function run(): void
    {
        $kits = [
            // PLANOS DO SISTEMA (vitrine do contador) — a escada fiscal recriada como kits
            // (migração escada→à la carte 2026-07-22). `sistema=true` os coloca na seção "Planos do
            // contador"; nomes sinalizam o público. Gratuito = só a situação cadastral (R$ 0).
            [
                'slug' => 'fiscal-gratuito',
                'nome' => 'Cadastral do Contador (Grátis)',
                'descricao' => 'Confirma que o CNPJ existe, está ativo e com endereço válido. Sem custo.',
                'fontes' => ['cadastro'],
                'desconto_percentual' => 0,
                'sistema' => true,
                'ordem' => 10,
            ],
            [
                'slug' => 'fiscal-validacao',
                'nome' => 'Validação',
                'descricao' => 'Raio-X cadastral com parecer fiscal: regime tributário, Simples, QSA e CNAEs.',
                // 🔴 DESATIVADO em 2026-09-03. `analise_fiscal` saiu quando o raio-X tributário
                // voltou para o `cadastro` grátis, e o que sobrou aqui ficou IDÊNTICO ao
                // 'fiscal-gratuito' acima — dois cards com as mesmas fontes e o mesmo preço.
                //
                // Fica no seeder, desativado, em vez de sumir: o slug existe em produção e
                // `firstOrCreate` não o recria; apagar a entrada só faria uma instalação nova
                // divergir do que está no ar. Reativar é uma linha, se a Validação voltar a ter
                // conteúdo próprio.
                'fontes' => ['cadastro'],
                'ativo' => false,
                'desconto_percentual' => 0,
                'sistema' => true,
                'ordem' => 11,
            ],
            [
                'slug' => 'fiscal-licitacao',
                'nome' => 'Licitação',
                'descricao' => 'Análise fiscal + CND Federal, FGTS e CNDT para editais e contratos.',
                'fontes' => ['cadastro', 'cnd_federal', 'crf_fgts', 'cndt'],
                'desconto_percentual' => 0,
                // Preço de vitrine abaixo da soma das avulsas (R$ 4,00): o kit é o desconto.
                'preco_fixo' => 3.00,
                'sistema' => true,
                'ordem' => 12,
            ],
            [
                'slug' => 'fiscal-compliance',
                'nome' => 'Compliance',
                'descricao' => 'Regularidade fiscal e trabalhista completa: federais + estaduais/municipais + SINTEGRA.',
                'fontes' => ['cadastro', 'cnd_federal', 'crf_fgts', 'cndt', 'cnd_estadual', 'cnd_municipal', 'sintegra'],
                'desconto_percentual' => 0,
                // R$ 5,00 sobre soma avulsa de R$ 7,00. Custo do provedor é R$ 3,00 → margem R$ 2,00.
                'preco_fixo' => 5.00,
                'sistema' => true,
                'ordem' => 13,
            ],
            [
                'slug' => 'licitacao',
                'nome' => 'Kit Licitação',
                'descricao' => 'Regularidade fiscal completa + integridade (TCU/CEIS/CNEP) para habilitação em licitações.',
                'fontes' => ['cnd_federal', 'cnd_estadual', 'cnd_municipal', 'crf_fgts', 'cndt', 'sintegra', 'certidao_tcu', 'ceis', 'cnep'],
                'desconto_percentual' => 10,
                'ordem' => 1,
            ],
            [
                'slug' => 'contencioso',
                'nome' => 'Kit Contencioso',
                'descricao' => 'Panorama pré-petição: certidões judiciais, ações trabalhistas, protestos e falência.',
                'fontes' => ['certidao_stj', 'certidao_trf', 'ceat_trt', 'certidao_mpt', 'certidao_mpf', 'protestos', 'falencias'],
                // Sem desconto: o kit vale a soma das avulsas (R$ 5,00 nas fontes hoje disponíveis).
                'desconto_percentual' => 0,
                'ordem' => 2,
            ],
            [
                'slug' => 'due-diligence',
                'nome' => 'Kit Due Diligence',
                'descricao' => 'Todas as fontes disponíveis: fiscal, judicial, integridade e passivo oculto.',
                'fontes' => [
                    'cnd_federal', 'cnd_estadual', 'cnd_municipal', 'crf_fgts', 'cndt', 'sintegra',
                    'certidao_stj', 'certidao_trf', 'ceat_trt', 'certidao_mpt', 'certidao_mpf',
                    'certidao_tcu', 'improbidade', 'ceis', 'cnep', 'protestos', 'falencias',
                ],
                'desconto_percentual' => 15,
                'ordem' => 3,
            ],

            // VERTICAL IMOBILIÁRIA (F1, 2026-07-30) — `docs/verticais/imobiliaria.md`.
            // Zero fonte nova: rodam sobre fontes JÁ ATIVAS, validadas uma a uma contra `pronta()` e
            // `aceitaPessoa()`. O que trava uma escritura é fraude à execução, e ela vive no
            // CPF/CNPJ do vendedor — não na matrícula.
            //
            // 🔴 **KIT NACIONAL NÃO CARREGA FONTE DE SP.** As fontes paulistas
            // (`tjsp_*`, `pge_sp_*`, `pref_sp_cadin`, `cenprot_sp_protestos`) **não sobrescrevem
            // `aplicavelPara()`** — herdam `true` da base e RODAM E COBRAM para alvo de qualquer UF,
            // devolvendo "nada consta" porque o alvo simplesmente não litiga em São Paulo. Vender
            // isso num kit nacional é falso negativo a preço cheio, o defeito que tirou o
            // `trf2_processos` do ar.
            //
            // O gate NÃO pode ser por UF do alvo: alguém domiciliado na Bahia pode perfeitamente ser
            // executado em São Paulo, então bloquear por UF esconderia achado real. A correção certa
            // é de EMPACOTAMENTO — SP vira complemento explícito, escolhido por quem sabe que o
            // negócio é paulista.
            //
            // São DOIS kits de vendedor porque `cnd_estadual`, `cnd_municipal` e `ceat_trt` não
            // atendem PF, e o residencial é dominado por vendedor pessoa física.
            [
                'slug' => 'imobiliaria-vendedor-pj',
                'nome' => 'Due Diligence do Vendedor (PJ)',
                'descricao' => 'Antes de assinar: dívida ativa, execução federal e trabalhista e integridade '
                    .'da empresa vendedora. Cobertura nacional.',
                'fontes' => [
                    'cadastro', 'cnd_federal', 'cnd_estadual', 'cnd_municipal',
                    'pgfn_devedores', 'cndt', 'ceat_trt',
                    'certidao_trf', 'certidao_stj',
                    'improbidade', 'ceis', 'cnep',
                ],
                'desconto_percentual' => 15,
                'ordem' => 20,
            ],
            [
                'slug' => 'imobiliaria-vendedor-pf',
                'nome' => 'Due Diligence do Vendedor (PF)',
                'descricao' => 'A mesma varredura para vendedor pessoa física: dívida ativa federal, certidões '
                    .'judiciais e integridade. Cobertura nacional.',
                'fontes' => [
                    'cadastro_pf', 'cnd_federal', 'cndt',
                    'certidao_stj', 'certidao_trf', 'certidao_mpf',
                    'pgfn_devedores', 'mte_certidao_debitos',
                    'improbidade', 'ceis', 'cnep',
                ],
                'desconto_percentual' => 15,
                'ordem' => 21,
            ],
            [
                'slug' => 'imobiliaria-locacao-inquilino',
                'nome' => 'Locação — Inquilino',
                'descricao' => 'Triagem de candidato à locação: dívida ativa federal, débitos trabalhistas e '
                    .'situação cadastral. Cobertura nacional.',
                // 🔴 `antecedentes_pf` e `mandado_prisao` NÃO entram: antecedente criminal não tem
                // base legal para triagem de inquilino. Vender isso é passivo, não feature.
                // ⚠️ Kit propositalmente ENXUTO. O sinal que mais importa em locação é o PROTESTO, e
                // a fonte nacional (`protestos`, IEPTB) está PAUSADA na origem — a de SP existe, mas
                // é regional e por isso vive no complemento. Enquanto o IEPTB não voltar, este kit
                // não é "análise de locação completa"; não vender como se fosse.
                'fontes' => ['cadastro_pf', 'cnd_federal', 'cndt', 'pgfn_devedores'],
                'desconto_percentual' => 10,
                'ordem' => 22,
            ],
            [
                'slug' => 'complemento-sao-paulo',
                'nome' => 'Complemento São Paulo',
                'descricao' => 'Acrescenta a camada paulista a qualquer diligência: processos no TJSP (1º e 2º '
                    .'grau), dívida ativa estadual e municipal e protestos em cartório de SP. Só faz sentido '
                    .'quando o alvo litiga, deve ou protesta em São Paulo.',
                // Transversal aos verticais: serve imobiliária, advogado e contador. Fica FORA dos
                // kits nacionais de propósito — ver o comentário acima.
                'fontes' => [
                    'tjsp_primeiro_grau', 'tjsp_segundo_grau',
                    'pge_sp_divida_ativa', 'pge_sp_cndt',
                    'pref_sp_cadin', 'cenprot_sp_protestos',
                ],
                'desconto_percentual' => 10,
                'ordem' => 23,
            ],

            // BUSCA DE BENS (F1, 2026-08-11) — `docs/produtos/busca-de-bens/README.md`.
            // Zero fonte nova: só as que DESCOBREM bem a partir do CPF/CNPJ, sem exigir o
            // identificador do bem. As que aprofundam um bem já identificado (`car_imovel`,
            // `cafir_imovel`, `nirf_imovel`, `sncr_ccir`, `registradores_matricula`) ficam FORA —
            // num kit elas rodariam sem o parâmetro que as define e o cliente pagaria por nada.
            //
            // 🔴 `spu_certidao_imoveis` NÃO entra, apesar de estar liberada: ela devolve a MESMA
            // `lista_imoveis` da `spu_dados_imoveis` (a certidão é a irmã documental da ficha).
            // Vender as duas juntas cobra duas vezes pela mesma descoberta. A certidão é
            // aprofundamento — clique explícito com preço à vista, na tela de Busca de Bens.
            //
            // ⚠️ Kit único (não há par PF/PJ): as quatro declaram `aceitaPessoa() = ['PF','PJ']`.
            // Os kits da imobiliária são dois porque `cnd_estadual`/`cnd_municipal`/`ceat_trt` não
            // atendem PF — aqui não existe essa assimetria, e dois kits idênticos divergem no admin.
            //
            // ⚠️ `bcb_valores_receber` fica INDISPONÍVEL (sem cobrar) quando falta a data de
            // nascimento do CPF ou a data de abertura do CNPJ — ver `aplicavelPara()`. A tela
            // avisa ANTES do clique; o kit não tem como garantir o dado.
            [
                'slug' => 'busca-de-bens',
                'nome' => 'Busca de Bens',
                // ⚠️ `descricao` é varchar(255): texto maior estoura o insert do seeder.
                'descricao' => 'Participações societárias na base da Receita, imóveis da União, '
                    .'parcelas rurais do INCRA, marcas no INPI e valores a receber no Banco Central, '
                    .'no nome de um CPF/CNPJ. Não alcança veículo nem conta bancária.',
                // `participacao_societaria` entrou em 2026-08-18 (§11.6): é a única classe de bem
                // do kit sem custo de provedor — sai do dump da RFB carregado aqui dentro — e a
                // que mais aparece em devedor urbano, para quem as outras quatro voltam vazias.
                'fontes' => ['spu_dados_imoveis', 'sigef_parcelas', 'inpi_marcas_titular', 'bcb_valores_receber', 'participacao_societaria'],
                'desconto_percentual' => 10,
                'ordem' => 30,
            ],

            // ENDEREÇO ATUALIZADO (17/12/2026, etapa 2 do "Endereço mais provável"). As duas fontes
            // num clique: a localização traz endereços, telefones e parentes; o bureau traz a data
            // em que a pessoa foi vista em cada endereço. O resultado mostra o mais provável
            // (`EnderecoMaisProvavel`). No plano, cada uma gasta a própria cota (1 de localização +
            // 1 de crédito). Avulso, R$ 24,90 (Felipe, 18/12/2026): 16,44% a menos que os R$ 29,80
            // das duas separadas. É percentual, e não preço fixo, para o plano não pagar mais caro.
            [
                'slug' => 'endereco-atualizado',
                'nome' => 'Endereço atualizado',
                'descricao' => 'Contatos e endereços pelo CPF junto do bureau de crédito, num clique só. '
                    .'O resultado mostra o endereço mais recente, com a data em que a pessoa foi vista ali.',
                'fontes' => ['investigativa_cpf', 'cadastro_quod'],
                'desconto_percentual' => 16.44,
                'ordem' => 31,
            ],
        ];

        foreach ($kits as $kit) {
            ConsultaKit::firstOrCreate(['slug' => $kit['slug']], $kit);
        }
    }
}
