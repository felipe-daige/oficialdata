<?php

namespace App\Support\Landing;

/** Catálogo público por ferramenta: páginas, fluxograma, navegação e sitemap. */
final class FerramentasPublicas
{
    public const SLUGS = ['consultas', 'imoveis', 'investigacao', 'calculadoras', 'monitoramento', 'fiscal', 'escritorio', 'relatorios'];

    public static function all(): array
    {
        return [
            'consultas' => [
                'nome' => 'Consultas',
                'titulo' => 'A informação certa começa na fonte.',
                'resumo' => 'Consulte pessoas e empresas, reúna certidões e preserve a origem de cada resultado.',
                'icone' => '<circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/>',
                'nota' => 'Cobertura, disponibilidade e preço são apresentados antes da execução. Fontes externas podem estar indisponíveis; resultados nominais exigem conferência.',
                'etapas' => ['Escolha o alvo e as fontes', 'Confira a prévia de cobrança', 'Receba resultados e comprovantes'],
                'opcoes' => [['cpf-cnpj', 'CPF e CNPJ', 'Comece pela pessoa ou empresa', 'Reúna dados cadastrais e organize os retornos em torno do mesmo alvo. A consulta pública de CNPJ também está disponível sem cadastro.'], ['certidoes', 'Certidões', 'Evidência para a sua análise', 'Consulte as certidões disponíveis para o alvo e preserve os comprovantes retornados pela origem, com histórico e validade quando informada.'], ['processos', 'Busca processual', 'Do documento à relação de processos', 'Pesquise por CPF ou CNPJ nos tribunais cobertos e organize os processos encontrados antes de escolher quais acompanhar.']],
            ],
            // Registro de imóveis (04/12/2026): tudo o que se vende do cartório numa página, por necessidade. Os
            // produtos e preços vêm vivos do catálogo (`ImoveisPublicos`); aqui fica só o texto da página.
            'imoveis' => [
                'nome' => 'Imóveis e cartório',
                'titulo' => 'O registro de imóveis inteiro, sem ir ao cartório.',
                'resumo' => 'Descubra os imóveis de uma pessoa ou empresa, leia a matrícula, peça certidões ao cartório, vigie a matrícula e protocole títulos para registro, com o total antes de pagar.',
                'icone' => '<path d="m3 11 9-7 9 7"/><path d="M5 10v10h14V10"/><path d="M10 20v-6h4v6"/>',
                'nota' => 'O valor do cartório é fixado por lei em cada estado e vem somado à nossa taxa: você vê o total antes de pagar. O prazo de cada pedido é o do cartório. A pesquisa de matrículas aponta onde procurar; a prova é a matrícula ou a certidão.',
                'etapas' => ['Informe o CPF, o CNPJ ou a matrícula', 'Confira o total com o valor do cartório', 'Receba o documento do cartório na plataforma'],
                'opcoes' => [
                    ['descobrir', 'Descobrir os imóveis', 'Quais imóveis estão em nome desta pessoa?', 'Pesquise por CPF ou CNPJ em um estado ou no Brasil inteiro e descubra em quais cartórios há matrícula. A pesquisa qualificada confirma o direito e os ônus de cada imóvel.'],
                    ['matricula', 'Ler a matrícula', 'O que diz a matrícula do imóvel', 'Veja a matrícula em minutos ou peça a certidão de inteiro teor, com fé pública, para levar ao negócio, ao processo ou ao banco.'],
                    ['certidoes', 'Certidões do cartório', 'A certidão que o negócio pede', 'Ônus, vintenária, propriedade, negativa de penhor, usucapião, por quesitos e outras, pedidas ao cartório certo e entregues em PDF.'],
                    ['vigiar', 'Vigiar a matrícula', 'Saiba quando entra um ato novo', 'O monitor registral acompanha a matrícula pelo período contratado e avisa quando o cartório registra penhora, hipoteca, venda ou outro ato.'],
                    ['registrar', 'Registrar um título', 'Mande o título para registro sem ir ao balcão', 'Envie a escritura ou o contrato assinado ao cartório pelo protocolo eletrônico, pague a prenotação e acompanhe a análise até o registro.'],
                    ['prefeitura-rural', 'Prefeitura e imóvel rural', 'O que mais pesa sobre o imóvel', 'Débitos de IPTU, imóveis da União, cadastro ambiental rural e cadastro fiscal do imóvel rural, na mesma conta.'],
                ],
            ],
            'investigacao' => [
                'nome' => 'Investigação',
                'titulo' => 'Investigação de CPF e CNPJ: pessoas, empresas e bens.',
                'resumo' => 'Conecte pessoas, empresas e bens em um mapa de investigação com origem, contexto e anotações, e localize a parte quando o caso exige citação, cobrança ou conferência.',
                'icone' => '<circle cx="12" cy="12" r="3"/><circle cx="4" cy="4" r="2"/><circle cx="20" cy="4" r="2"/><circle cx="4" cy="20" r="2"/><circle cx="20" cy="20" r="2"/><path d="m6 6 4 4m4 4 4 4M18 6l-4 4m-4 4-4 4"/>',
                // 🔴 A trava anda junto da capacidade, e não é adorno jurídico: é o que separa
                // ferramenta profissional de venda de dado pessoal ao público. Localização e renda
                // ficam em itens SEPARADOS de propósito — a primeira vem de agregador privado e
                // exige liberação por conta (`advocacia.fontes_liberacao_por_conta`), a segunda vem
                // de bureau com contrato e exige só finalidade e depósito. Numa linha só, a mais
                // frágil contaminaria a mais defensável. Decisão de 2026-10-28; anunciar a
                // CAPACIDADE pelo resultado, nunca a fonte nem o campo devolvido.
                'nota' => 'Vínculos, matches e estimativas são insumos de análise, não prova de identidade, propriedade, renda ou irregularidade. A localização de pessoas é destinada ao exercício profissional de advogados, imobiliárias e contadores: exige conta aprovada para esse uso, finalidade declarada a cada consulta e fica registrada em trilha. Não atendemos uso pessoal nem consulta sobre terceiros sem finalidade legítima. Consultas adicionais têm disponibilidade, cobertura e cobrança próprias.',
                'etapas' => ['Comece por uma pessoa ou empresa', 'Explore os vínculos e consulte as fontes', 'Salve a investigação e suas anotações'],
                'opcoes' => [['vinculos', 'Vínculos societários', 'A rede de um CPF ou CNPJ', 'Explore participações societárias, empresas e sócios em um canvas relacional. Cada ligação mantém o contexto que explica por que os alvos estão conectados.'], ['bens', 'Busca de bens', 'Patrimônio com origem identificada', 'Reúna os bens e apontamentos das fontes consultadas. A cobertura varia por tipo de bem e origem; um apontamento não equivale à confirmação de propriedade.'], ['localizacao', 'Localização da parte', 'Encontre quem você precisa citar, cobrar ou conferir', 'Reúna contato, endereço e pessoas relacionadas à parte do caso, para citação, cobrança, due diligence ou conferência antes de fechar negócio. Disponível para conta aprovada para esse uso, com finalidade declarada a cada consulta e registro de quem consultou.'], ['renda', 'Renda presumida', 'Capacidade de pagamento antes de assinar', 'Estime faixa de renda e classe econômica de um CPF para avaliar inquilino, fiador ou devedor. É estimativa estatística, não renda declarada, e a cobertura varia: há CPF sem informação na base. Exige finalidade declarada e primeiro depósito.'], ['canvas', 'Canvas relacional', 'Uma investigação que você pode continuar', 'Organize nós, relações e anotações, expanda os alvos relevantes e retome a investigação salva.']],
            ],
            'calculadoras' => [
                'nome' => 'Calculadoras',
                'titulo' => 'Cálculos judiciais e processuais com memória de cálculo.',
                'resumo' => 'Atualize valores, prepare o cumprimento de sentença, estime custas processuais e compare regimes tributários com assistentes em etapas.',
                'icone' => '<rect x="4" y="2" width="16" height="20" rx="3"/><path d="M8 6h8M8 11h2m4 0h2M8 15h2m4 0h2M8 19h2m4 0h2"/>',
                'nota' => 'Você define as premissas do caso e revisa o resultado. Atualização, cumprimento de sentença e custas processuais têm finalidades distintas; os totais não são somados automaticamente.',
                'etapas' => ['Escolha a pergunta do seu caso', 'Informe valores, datas e premissas', 'Revise o resultado e suas premissas'],
                'opcoes' => [['sentenca', 'Cumprimento de sentença', 'Prepare o valor da execução', 'Informe a condenação e organize correção, juros, multa e honorários aplicáveis, incluindo as opções do art. 523. O assistente orienta o preenchimento em etapas.'], ['atualizacao', 'Atualizar um valor', 'Quanto vale hoje um valor de outra data?', 'Escolha datas e critérios de correção e juros. Consulte a prévia e revise a memória de cálculo antes de usar o resultado.'], ['custo', 'Custas processuais', 'Quanto custa conduzir este caso?', 'Organize despesas, trabalho e período estimado para analisar o custo total e líquido do processo, separado do valor devido pela parte.'], ['regimes-tributarios', 'Regimes tributários', 'Compare a carga tributária do seu cenário', 'Informe atividade, valores anuais e condições da empresa em quatro etapas. Compare estimativas de Simples Nacional, lucro presumido e lucro real, com as premissas e limitações de cada regime.']],
            ],
            'monitoramento' => [
                'nome' => 'Processos',
                'titulo' => 'A consulta termina. O acompanhamento continua.',
                'resumo' => 'Busque processos por número, CPF, CNPJ ou OAB. Monitore movimentações, vigie novas ações de uma parte e organize histórico, publicações e agenda nos tribunais cobertos.',
                'icone' => '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/>',
                'nota' => 'Cadência, cobertura e cobrança dependem do monitoramento escolhido. Monitorar um processo e vigiar uma parte são serviços distintos; alertas apoiam a revisão da equipe.',
                'etapas' => ['Escolha o que acompanhar', 'Configure o acompanhamento disponível', 'Receba mudanças e consulte o histórico'],
                'opcoes' => [['processos', 'Movimentações', 'O histórico do processo em um só lugar', 'Acompanhe as movimentações dos processos nos tribunais cobertos e consulte a linha do tempo com os retornos preservados.'], ['parte', 'Vigilância da parte', 'Uma ação nova merece atenção', 'Vigie a relação de processos de uma pessoa ou empresa nos tribunais e graus disponíveis. Novidades aparecem em relação à linha de base do acompanhamento.'], ['regularidade', 'Regularidade fiscal', 'A carteira acompanhada ao longo do tempo', 'Acompanhe a situação da carteira de CNPJs e os resultados fiscais relevantes, organizando alertas e histórico para revisão.']],
            ],
            'fiscal' => [
                'nome' => 'Inteligência fiscal',
                'titulo' => 'Transforme escrituração em contexto.',
                'resumo' => 'Importe SPED e XML, explore o BI fiscal e priorize a revisão de contrapartes com o Score de Risco.',
                'icone' => '<path d="M4 3v18h17M8 16v-4m5 4V8m5 8V5"/>',
                'nota' => 'Score de Risco indica risco de regularidade. Estimativas de crédito IBS/CBS são instrumentos de planejamento, não apuração nem garantia de aproveitamento.',
                'etapas' => ['Importe os documentos da carteira', 'Explore dados por competência e participante', 'Revise sinais, divergências e relatórios'],
                'opcoes' => [['documentos', 'SPED e XML', 'O documento vira uma base navegável', 'Importe EFD ICMS/IPI, EFD PIS/COFINS e XML para consultar notas, itens, participantes e apurações extraídos.'], ['bi', 'BI fiscal', 'Investigue a operação por competência', 'Explore dashboards, cruzamentos e o Resumo Fiscal com filtros da carteira. A análise mantém o caminho até os documentos que explicam os números.'], ['score', 'Score de Risco', 'Priorize as contrapartes que exigem revisão', 'Combine os sinais disponíveis de cadastro e regularidade fiscal para orientar a revisão da carteira, preservando o contexto da consulta.']],
            ],
            'escritorio' => [
                'nome' => 'Rotina do escritório',
                'titulo' => 'Organização do escritório: clientes, tarefas e equipe.',
                'resumo' => 'Organize a rotina do escritório de advocacia: clientes, tarefas, responsáveis, conversas da equipe, prazos e arquivos no mesmo sistema.',
                'icone' => '<rect x="3" y="6" width="18" height="15" rx="2"/><path d="M8 6V3h8v3M3 12h18M10 12v3h4v-3"/>',
                'nota' => 'Recursos, permissões e armazenamento seguem as condições da conta. A agenda apoia a organização; a conferência dos prazos processuais continua com o profissional.',
                'etapas' => ['Organize clientes e responsáveis', 'Conecte arquivos e trabalho em andamento', 'Compartilhe o contexto com a equipe'],
                'opcoes' => [['tarefas', 'Tarefas e revisão', 'Delegue e acompanhe a entrega', 'Crie tarefas avulsas ou vinculadas a clientes, consultas, investigações e processos. Defina responsável, prioridade e data de entrega; acompanhe execução, revisão e histórico.'], ['mensagens', 'Chat e conversas da equipe', 'O contexto acompanha a conversa', 'Troque mensagens internas, mencione colegas e compartilhe anexos privados. Converse sobre um caso sem precisar criar uma tarefa.'], ['prazos', 'Prazos e agenda', 'A próxima ação tem lugar na rotina', 'Organize os prazos processuais e integre os eventos disponíveis ao calendário do escritório.'], ['arquivos', 'Arquivos', 'Documentos e comprovantes organizados', 'Mantenha uploads privados e comprovantes arquivados, respeitando a quota de armazenamento da conta e a preservação da trilha fiscal.'], ['equipe', 'Clientes e equipe', 'Continuidade entre as pessoas do escritório', 'Organize a carteira, os acessos e as permissões para que o histórico de trabalho permaneça associado à conta.']],
            ],
            'relatorios' => [
                'nome' => 'Relatórios e dossiês',
                'titulo' => 'Relatórios de CPF, CNPJ e processos com origem e contexto.',
                'resumo' => 'Reúna resultados de consultas, investigações e processos em documentos para revisão e compartilhamento. Conheça os formatos e a disponibilidade de cada relatório.',
                'icone' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M8 13h8M8 17h8"/>',
                'nota' => 'Exportações dependem do módulo e dos dados consultados. Essencial, Completo, Busca de Bens e Inquilino estão implementados com acesso restrito ao administrador; ainda não estão liberados para contratação geral. O relatório de compra de imóvel está planejado. Relatórios não substituem certidões oficiais nem revisão profissional.',
                'etapas' => ['Escolha o formato disponível na sua conta', 'Reúna resultados com fontes e datas', 'Revise o documento e compartilhe'],
                'opcoes' => [
                    ['consultas', 'PDF de consultas', 'Resultados e comprovantes em um documento', 'Exporte o lote de consultas com panorama, resultados por fonte e documentos oficiais quando retornados pela origem.'],
                    ['investigacao', 'Dossiê investigativo', 'Da rede de relações ao dossiê', 'Gere um dossiê da investigação salva, com rede, achados, leitura assistida e anexos disponíveis. A geração tem cobrança e condições próprias.'],
                    ['processos', 'Relatório processual', 'Compartilhe o histórico do caso', 'Exporte partes e linha do tempo dos processos da sua carteira, conforme os dados disponíveis. Cálculos judiciais também têm memória e PDF próprios.'],
                    ['matricula', 'Leitura de matrícula por IA', 'Dono, transmissões e ônus do documento', 'A leitura assistida trabalha sobre o PDF de matrícula já arquivado e organiza identificação do imóvel, donos, transmissões e ônus para revisão. Tem cobrança própria e acesso restrito ao administrador; não substitui a matrícula oficial nem análise jurídica.'],
                    ['due-diligence', 'Relatórios de due diligence', 'Pessoa, empresa, bens e locação', 'Essencial reúne diligência oficial; Completo acrescenta crédito de bureau privado; Busca de Bens organiza achados patrimoniais; Inquilino apoia a análise de locação. Estes quatro formatos seguem restritos ao administrador, sem contratação geral.'],
                ],
            ],
        ];
    }
}
