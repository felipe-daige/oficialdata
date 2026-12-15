<?php

namespace App\Support\Ficha;

/**
 * Conteúdo da página de cada ficha (desenho aprovado pelo Felipe em 03/12/2026).
 *
 * Nome, pergunta e prazo seguem em `ProdutosFicha`; aqui fica o que só a página mostra. Regras:
 * - só promete o que o pedido da Ficha entrega HOJE. Ele leva UM vendedor e não manda o SQL de São
 *   Paulo, então nada de "até 4 vendedores" nem de tombamento e desapropriação;
 * - a página da ficha não manda comprar em "Documentos avulsos" (que vende matrícula, inteiro teor e pesquisa
 *   prévia desde 03/12/2026): a ficha é o pacote, e o documento solto não leva a tradução nem o semáforo;
 * - o carimbo do exemplo segue a regra real (`SemaforoImovel`): financiamento aberto é AMARELO;
 * - trecho de documento é inventado e a página diz isso. `[[...]]` vira marca-texto.
 * Texto lido pelo cliente, sem travessão. Tons: verde, amarelo, info (azul), livro.
 */
final class PaginaFicha
{
    /** @return array<string, mixed> */
    public static function de(string $slug): array
    {
        return self::todas()[$slug];
    }

    /** @return array<string, array<string, mixed>> */
    public static function todas(): array
    {
        return [
            'posso-comprar' => [
                'resumo_card' => 'Confira a matrícula, as pendências do vendedor e o IPTU nas cidades atendidas.',
                'momento' => 'Para quem vai comprar',
                'escolha' => ['Vou comprar', 'casa'],
                'lead' => 'Antes de dar o sinal, saiba se o imóvel ou quem está vendendo podem travar o negócio.',
                'verbo' => 'Conferir',
                'acao' => 'Conferir este imóvel',
                'rotulo_uf' => 'Estado do imóvel',
                'nota_base' => '1 vendedor, os outros donos e o cônjuge que a matrícula mostrar, e até 2 donos anteriores',
                'em_maos' => 'o número da matrícula e do cartório; nome e CPF ou CNPJ de quem vende; data de nascimento, se for pessoa física.',
                'passo1' => 'Informe o imóvel e quem vende',
                'passo4' => 'Com o sinal, os motivos e a lista do que pedir ao vendedor.',
                'fontes' => ['Registro de Imóveis', 'Tribunais', 'Cartórios de protesto', 'Dívida ativa da União', 'Prefeituras atendidas'],
                'itens' => [
                    ['A matrícula explicada', 'Dono atual, donos anteriores, penhora, hipoteca e outros ônus, em português simples.'],
                    ['Quem vende é o dono?', 'Conferimos o vendedor com o dono que está na matrícula.'],
                    ['Processos, protestos e dívidas do vendedor', 'O que pode travar a venda agora ou anulá-la depois.'],
                    ['Donos anteriores recentes', 'Processos contra quem vendeu o imóvel nos últimos 5 anos, até 2 donos.'],
                    ['O IPTU', 'A situação na prefeitura, nas cidades atendidas.'],
                    ['O que pedir ao vendedor', 'Uma lista do que não dá para consultar pela internet.'],
                ],
                'exemplo' => [
                    'tom' => 'amarelo', 'carimbo' => 'Atenção', 'data' => 'conferida em 03/12/2026',
                    'meta' => 'Matrícula 48.213, 4º Registro de Imóveis de São Paulo',
                    'linhas' => [
                        ['verde', 'Matrícula', 'Sem penhora, hipoteca ou indisponibilidade', 'Verde'],
                        ['amarelo', 'Vendedor', '1 protesto de R$ 2.340, de março de 2025', 'Amarelo'],
                        ['verde', 'Processos', 'Nenhum contra o vendedor no TJSP e no TRF3', 'Verde'],
                        ['verde', 'IPTU', 'Sem débito na prefeitura', 'Verde'],
                    ],
                    'caixa' => ['amarelo', 'O que fazer antes do sinal', 'Peça ao vendedor o comprovante de quitação do protesto, ou desconte o valor no preço.'],
                ],
                'demo' => [
                    'titulo' => 'A matrícula, traduzida',
                    'apoio' => 'O cartório escreve para o cartório. A ficha escreve para quem vai assinar.',
                    'cabecalho' => ['Livro 2, Registro Geral', 'Matrícula 48.213'],
                    'direita' => 'Na ficha',
                    'linhas' => [
                        ['R.5/48.213. Em 11 de maio de 2016. COMPRA E VENDA. Os proprietários [[venderam o imóvel a JOSÉ EXEMPLO DA SILVA]], pelo valor de R$ 420.000,00.', 'verde', 'Quem vende é o dono', 'O vendedor informado confere com o último registro de compra.'],
                        ['R.6/48.213. Na mesma data. HIPOTECA. O adquirente deu o imóvel [[em hipoteca ao BANCO EXEMPLO S.A.]], em garantia da dívida de R$ 250.000,00.', 'info', 'O imóvel já foi garantia de dívida', 'Uma hipoteca aberta condiciona a venda. Esta foi cancelada depois.'],
                        ['Av.8/48.213. Em 02 de junho de 2023. CANCELAMENTO. Fica [[cancelada a hipoteca do R.6]], conforme autorização do credor.', 'verde', 'A hipoteca acabou em 2023', 'Não há outra trava em vigor na matrícula.'],
                    ],
                ],
                'semaforo' => true,
                'nao_e' => [
                    'Não é certidão com fé pública. Para a escritura, o cartório pede a certidão de inteiro teor.',
                    'Não substitui um advogado quando o sinal der vermelho.',
                    'Não vê o que não está na internet. Para isso vem a lista do que pedir ao vendedor.',
                ],
                'faq' => [
                    ['Verde quer dizer imóvel livre?', 'Quer dizer que não encontramos impedimento nas bases consultadas e na leitura da matrícula. Confira a lista do que pedir ao vendedor antes de assinar.'],
                    ['E se o sinal der vermelho?', 'A ficha explica o motivo. Antes de pagar qualquer valor, leve o PDF a um advogado.'],
                    ['E se o imóvel tiver mais de um dono?', 'Os outros donos e o cônjuge que a matrícula mostrar com CPF ou CNPJ também são consultados, até 3 pessoas, sem custo. A ficha avisa quem falta, porque a venda precisa da assinatura de todos.'],
                    ['Onde acho o número da matrícula?', 'Na cópia da matrícula ou na escritura. O vendedor ou a imobiliária costuma ter.'],
                ],
            ],
            'pronto-para-anunciar' => [
                'resumo_card' => 'Veja o que pode travar a venda antes de anunciar o imóvel.',
                'momento' => 'Para quem vai vender',
                'escolha' => ['Vou vender', 'chave'],
                'lead' => 'Descubra antes do comprador o que pode travar a venda, e chegue à negociação com as respostas.',
                'verbo' => 'Conferir',
                'acao' => 'Conferir meu imóvel',
                'rotulo_uf' => 'Estado do imóvel',
                'nota_base' => 'Matrícula, IPTU e processos do dono',
                'em_maos' => 'o número da matrícula e do cartório; nome e CPF ou CNPJ do dono; data de nascimento, se for pessoa física.',
                'passo1' => 'Informe o imóvel e o dono',
                'passo4' => 'Com o que pode travar a venda e o que resolver antes de anunciar.',
                'fontes' => ['Registro de Imóveis', 'Tribunais', 'Prefeituras atendidas'],
                'itens' => [
                    ['A matrícula explicada', 'Quem é o dono, e se há penhora, hipoteca ou financiamento em aberto.'],
                    ['O IPTU', 'A situação na prefeitura, nas cidades atendidas.'],
                    ['Os processos do dono', 'Um resumo dos processos que apareceram nas consultas.'],
                ],
                'exemplo' => [
                    'tom' => 'amarelo', 'carimbo' => 'Atenção', 'data' => 'conferida em 03/12/2026',
                    'meta' => 'Matrícula 17.902, 1º Registro de Imóveis de Belo Horizonte',
                    'linhas' => [
                        ['verde', 'Dono na matrícula', 'Confere com quem vai vender', 'Verde'],
                        ['amarelo', 'Financiamento', 'Alienação fiduciária a um banco, em aberto', 'Amarelo'],
                        ['verde', 'Processos do dono', 'Nenhum no TJMG e no TRF6', 'Verde'],
                        ['verde', 'IPTU', 'Sem débito na prefeitura', 'Verde'],
                    ],
                    'caixa' => ['amarelo', 'Antes de anunciar', 'Peça ao banco o saldo devedor. O comprador vai perguntar como ele será quitado na escritura.'],
                ],
                'demo' => [
                    'titulo' => 'O que o comprador vai ler',
                    'apoio' => 'Ele vai pedir a matrícula. Leia antes, com a explicação ao lado.',
                    'cabecalho' => ['Livro 2, Registro Geral', 'Matrícula 17.902'],
                    'direita' => 'Na ficha',
                    'linhas' => [
                        ['R.4/17.902. Em 20 de agosto de 2018. COMPRA E VENDA. O imóvel foi [[adquirido por MARIA EXEMPLO DE SOUZA]], pelo valor de R$ 380.000,00.', 'verde', 'Quem vai vender é a dona', 'O nome na matrícula confere com o do pedido.'],
                        ['R.5/17.902. Na mesma data. ALIENAÇÃO FIDUCIÁRIA. A adquirente [[alienou fiduciariamente o imóvel ao BANCO EXEMPLO S.A.]], em 360 parcelas.', 'amarelo', 'O financiamento continua aberto', 'Condiciona a venda: a dívida precisa ser resolvida na negociação.'],
                        ['Av.6/17.902. Em 09 de março de 2020. CONSTRUÇÃO. Averba-se a [[edificação de 84,00 m²]], conforme o habite-se.', 'verde', 'A construção está na matrícula', 'Compare a metragem com a do anúncio antes de publicar.'],
                    ],
                ],
                'semaforo' => false,
                'nao_e' => [
                    'Não é certidão com fé pública. Para a escritura, o cartório pede a certidão de inteiro teor.',
                    'Não avalia o preço do imóvel.',
                ],
                'faq' => [
                    ['Por que conferir antes de anunciar?', 'Penhora e financiamento aparecem quando o comprador pede a matrícula. Sabendo antes, você resolve ou explica.'],
                    ['Posso pedir para um imóvel que não é meu?', 'Só com autorização do dono. Você confirma isso no pedido.'],
                    ['A ficha serve para a escritura?', 'Não. A matrícula da ficha não tem fé pública. Para a escritura, o cartório pede a certidão de inteiro teor.'],
                ],
            ],
            'imoveis-da-pessoa' => [
                'resumo_card' => 'Localize indícios por CPF ou CNPJ. A matrícula confirma quem é o dono.',
                'momento' => 'Para quem precisa localizar',
                'titulo_card' => 'Busca de imóveis',
                'escolha' => ['Achar imóveis', 'lupa'],
                'lead' => 'Descubra em quais cartórios o CPF ou CNPJ aparece, e outros bens em nome da pessoa.',
                'verbo' => 'Buscar',
                'acao' => 'Buscar imóveis',
                'rotulo_uf' => 'Estado da busca',
                'nota_base' => 'Inclui os cadastros federais',
                'em_maos' => 'o nome e o CPF ou CNPJ da pessoa; os estados onde procurar; o motivo da busca, que fica no pedido.',
                'passo1' => 'Informe a pessoa e os estados',
                'passo4' => 'Com os cartórios em que a pessoa aparece e os outros bens encontrados.',
                'fontes' => ['Registro de Imóveis', 'Imóveis da União', 'Terras rurais do Incra', 'Banco Central', 'INPI'],
                'itens' => [
                    ['Cartórios em que a pessoa aparece', 'Nos estados que você escolher, com as matrículas encontradas.'],
                    ['Imóveis da União e terras rurais', 'Nos cadastros federais de imóveis e de terras.'],
                    ['Valores a receber e marcas', 'Valores a receber no Banco Central, para pessoa física, e marcas registradas.'],
                    ['Um aviso claro', 'É indício: só a matrícula confirma quem é o dono.'],
                ],
                'exemplo' => [
                    'tom' => 'info', 'carimbo' => '3 indícios', 'data' => 'em 03/12/2026',
                    'meta' => 'CPF ***.482.117-**, busca em SP',
                    'linhas' => [
                        ['livro', '2º Registro de Imóveis de Campinas', '1 matrícula', ''],
                        ['livro', '1º Registro de Imóveis de Santos', '2 matrículas', ''],
                        ['verde', 'Imóveis da União e terras rurais', 'Nada encontrado', ''],
                    ],
                    'caixa' => ['info', 'É indício, não prova', 'Só a matrícula confirma quem é o dono. Confira a matrícula de cada cartório encontrado.'],
                ],
                'demo' => [
                    'titulo' => 'Do nome ao imóvel',
                    'apoio' => 'Cada cartório mantém um índice de pessoas. A ficha consulta a central dos cartórios por CPF ou CNPJ.',
                    'cabecalho' => ['Livro 5, Indicador Pessoal', 'CPF ***.482.117-**'],
                    'direita' => 'Na ficha',
                    'linhas' => [
                        ['2º REGISTRO DE IMÓVEIS DE CAMPINAS. Consta o CPF pesquisado [[na matrícula 31.804]].', 'livro', 'Um indício em Campinas', 'A pessoa aparece nesta matrícula. Pode ser dona, antiga dona ou outra parte.'],
                        ['1º REGISTRO DE IMÓVEIS DE SANTOS. Consta o CPF pesquisado [[nas matrículas 9.117 e 22.450]].', 'livro', 'Dois indícios em Santos', 'Só a matrícula diz quem é o dono hoje.'],
                        ['IMÓVEIS DA UNIÃO E TERRAS RURAIS. Nenhum registro para o CPF pesquisado.', 'verde', 'Nada nos cadastros federais', 'Também conferimos valores a receber e marcas registradas.'],
                    ],
                ],
                'semaforo' => false,
                'nao_e' => [
                    'Não prova que a pessoa é dona. É indício, e a matrícula confirma.',
                    'Não acha imóvel que nunca foi registrado no nome dela, como um contrato de gaveta.',
                    'Só procura nos cartórios dos estados que você marcar.',
                ],
                'faq' => [
                    ['O resultado prova que a pessoa é dona?', 'Não. É indício. Só a matrícula de cada cartório encontrado confirma quem é o dono.'],
                    ['Por que o preço muda por estado?', 'A busca é feita nos cartórios de cada estado, e cada um tem a sua taxa, fixada por lei.'],
                    ['Preciso dizer o motivo da busca?', 'Sim. O pedido registra a finalidade, como inventário, partilha ou cobrança de uma dívida.'],
                ],
            ],
            'kit-da-escritura' => [
                'resumo_card' => 'As certidões que o tabelião pede para a escritura, emitidas e reunidas num PDF.',
                'momento' => 'Para quem vai comprar',
                'escolha' => ['Vou fazer a escritura', 'pasta'],
                'verbo' => 'Pedir',
                'acao' => 'Pedir o kit',
                'rotulo_uf' => 'Estado do imóvel',
                'nota_base' => '1 vendedor; cada vendedor a mais, '.PrecosVitrine::brl((float) config('relatorios.imovel.precos.vendedor_extra')).', até 4',
                'em_maos' => 'o número da matrícula e do cartório; nome, CPF e data de nascimento de cada vendedor.',
                'passo1' => 'Escolha o estado e informe o imóvel e quem vende',
                'passo4' => 'Com a pasta em PDF: a lista dos documentos e as certidões juntas.',
                'lead' => 'Os documentos que o cartório pede para a escritura, já emitidos e reunidos num lugar só.',
                'alternativa' => ['Enquanto isso, a ficha Posso comprar? confere o imóvel e o vendedor.', 'Ver Posso comprar?', 'posso-comprar'],
                'nao_e' => ['Não substitui a análise do tabelião.'],
                'fontes' => ['Registro de Imóveis', 'Órgãos que emitem as certidões', 'Prefeituras atendidas'],
                'exemplo' => [
                    'tom' => 'verde', 'carimbo' => 'Pronto', 'data' => 'reunido em 03/12/2026',
                    'meta' => 'Matrícula 48.213, 4º Registro de Imóveis do Rio de Janeiro',
                    'linhas' => [
                        ['verde', 'Certidão de inteiro teor', 'Com fé pública', 'Emitida'],
                        ['verde', 'Trabalhista (CNDT)', 'No CPF do vendedor', 'Emitida'],
                        ['verde', 'Cível estadual e federal', 'No CPF do vendedor', 'Emitidas'],
                        ['verde', 'Protestos', 'Consulta nacional', 'Emitida'],
                    ],
                    'caixa' => ['info', 'Pronto para o tabelião', 'Tudo num PDF, com a lista do que saiu e de onde pedir o que faltar.'],
                ],
                'demo' => [
                    'titulo' => 'A lista do tabelião, resolvida',
                    'apoio' => 'O que o cartório de notas costuma pedir, e o que vai chegar no kit.',
                    'cabecalho' => ['Documentos para a escritura', 'Compra e venda'],
                    'direita' => 'O que vem no kit',
                    'linhas' => [
                        ['Matrícula atualizada, [[em certidão de inteiro teor]].', 'verde', 'Certidão de inteiro teor', 'O conteúdo completo da matrícula, com fé pública.'],
                        ['Prova de [[ônus sobre o imóvel]].', 'amarelo', 'Na certidão de inteiro teor', 'Ela traz todos os registros da matrícula, inclusive os ônus. A certidão de ônus à parte ainda não vem no kit.'],
                        ['[[Certidões do vendedor]].', 'verde', 'Trabalhista, cível estadual e federal, protestos', 'Emitidas no nome e no CPF de quem vende, no estado do imóvel. Quem mora em outro estado também tem a cível do TJ de lá, quando esse estado já está no mapa.'],
                        ['Situação do [[IPTU]].', 'verde', 'Certidão de IPTU', 'Nas cidades atendidas.'],
                    ],
                ],
                'faq' => [
                    ['Quando o kit fica pronto?', 'A certidão de inteiro teor sai em até 1 dia útil na maioria dos cartórios, e as certidões do vendedor costumam sair no mesmo dia. Se o cartório demorar mais de 3 dias, nossa equipe acompanha o pedido.'],
                    ['Quais certidões do vendedor vêm?', 'Trabalhista (CNDT), cível do Tribunal de Justiça, cível da Justiça Federal e consulta nacional de protestos, no nome e no CPF de cada vendedor, no estado do imóvel. Quem mora em outro estado também tem a certidão cível do Tribunal de Justiça do estado onde mora, quando esse estado já está no mapa; senão, o kit diz onde pedir.'],
                    ['E o cônjuge do vendedor?', 'Se o vendedor for casado, o cônjuge também assina a escritura e o tabelião costuma pedir as certidões dele. Se a matrícula mostrar o cônjuge com CPF, juntamos as certidões dele sem custo. Só a certidão que pede data de nascimento fica de fora, porque a matrícula não traz essa data. Para ter todas, inclua o cônjuge como mais um vendedor, por '.PrecosVitrine::brl((float) config('relatorios.imovel.precos.vendedor_extra')).'.'],
                    ['Por que meu estado está apagado no mapa?', 'O estado acende quando todas as certidões do kit saem lá com nome, CPF e data de nascimento. Os outros acendem conforme a cobertura cresce.'],
                    ['E a certidão de ônus?', 'Por enquanto os ônus aparecem na própria certidão de inteiro teor, que mostra todos os registros da matrícula.'],
                    ['O que o kit confere?', 'Lemos a matrícula só para conferir se quem vende é o dono registrado, sem custo a mais. O kit não dá parecer: para isso existe a ficha Posso comprar?.'],
                ],
            ],
            'posso-alugar' => [
                'resumo_card' => 'Confira o inquilino e, se houver, o fiador e o imóvel dele.',
                'momento' => 'Para quem vai alugar',
                'escolha' => ['Vou alugar', 'perfil'],
                'verbo' => 'Conferir',
                'acao' => 'Conferir o inquilino',
                'rotulo_uf' => 'Estado do imóvel alugado',
                'nota_base' => 'Preço para inquilino pessoa física',
                'em_maos' => 'nome e CPF ou CNPJ do inquilino e o valor do aluguel; do fiador, se houver, o CPF, a data de nascimento e a matrícula do imóvel dele.',
                'passo1' => 'Informe o inquilino e o fiador',
                'passo4' => 'Com o sinal do inquilino, o parecer do fiador e a garantia sugerida.',
                'lead' => 'Antes de entregar as chaves, saiba se o inquilino é confiável e se o fiador tem mesmo um imóvel.',
                'alternativa' => ['Enquanto isso, a ficha Quais imóveis essa pessoa tem? mostra em quais cartórios o CPF do fiador aparece.', 'Ver a busca por CPF ou CNPJ', 'imoveis-da-pessoa'],
                'nao_e' => ['Só use com a autorização do inquilino, para a locação.', 'Não substitui um advogado quando o sinal der vermelho.'],
                'fontes' => ['Tribunais', 'Cartórios de protesto', 'Registro de Imóveis'],
                'exemplo' => [
                    'tom' => 'amarelo', 'carimbo' => 'Atenção', 'data' => 'conferida em 03/12/2026',
                    'meta' => 'Inquilino e fiador, pessoas físicas',
                    'linhas' => [
                        ['verde', 'Processos do inquilino', 'Nenhum encontrado', 'Verde'],
                        ['amarelo', 'Protestos e crédito', '1 protesto de R$ 870, de 2025', 'Amarelo'],
                        ['verde', 'Imóvel do fiador', 'Confirmado no cartório', 'Verde'],
                    ],
                    'caixa' => ['amarelo', 'Sugestão de garantia', 'Peça a quitação do protesto antes de assinar, ou some uma caução ao fiador.'],
                ],
                'demo' => [
                    'titulo' => 'O que dizem e o que se confirma',
                    'apoio' => 'A ficha vai conferir o cadastro antes de você entregar as chaves.',
                    'cabecalho' => ['Cadastro de locação', 'Inquilino e fiador'],
                    'direita' => 'Na ficha',
                    'linhas' => [
                        ['INQUILINO. Declara [[não ter processos nem dívidas]].', 'amarelo', 'Um protesto de R$ 870', 'Processos, protestos e crédito conferidos. Nenhum processo apareceu.'],
                        ['FIADOR. Declara [[possuir imóvel próprio]].', 'verde', 'Imóvel confirmado no cartório', 'Há imóvel registrado em nome do fiador.'],
                        ['GARANTIA. [[A combinar]].', 'info', 'Uma sugestão para o contrato', 'A garantia indicada a partir do que foi encontrado.'],
                    ],
                ],
                'faq' => [
                    ['Quanto tempo leva?', 'Sem fiador, costuma sair em minutos. Com fiador, a matrícula do imóvel dele depende do cartório; se ela não chegar em uma hora, a ficha sai sem ela e o valor da matrícula volta.'],
                    ['O inquilino precisa autorizar?', 'Sim. Ao pedir, você declara que o inquilino autorizou a análise para fins de locação.'],
                    ['O que é a sugestão de garantia?', 'Com base no que foi encontrado no inquilino e no fiador, a ficha indica a garantia que faz mais sentido para o contrato.'],
                ],
            ],
            'vigia-ate-a-escritura' => [
                'resumo_card' => 'Processos e protestos do vendedor conferidos toda semana, e a matrícula de novo na véspera.',
                'momento' => 'Para quem vai comprar',
                'escolha' => ['Já dei o sinal', 'relogio'],
                'verbo' => 'Pedir',
                'acao' => 'Pedir o vigia',
                'rotulo_uf' => 'Estado do imóvel',
                'nota_base' => '1 vendedor; cada vendedor a mais, '.PrecosVitrine::brl((float) config('relatorios.imovel.precos.vigia_vendedor_extra')).', até 4',
                'em_maos' => 'o número da matrícula e do cartório, o nome e o CPF ou CNPJ de cada vendedor e a data da escritura.',
                'passo1' => 'Informe o imóvel, quem vende e a data da escritura',
                'passo4' => 'Na véspera, o relatório final em PDF, com a matrícula de novo.',
                'lead' => 'Entre o sinal e a assinatura, um aviso se aparecer processo ou protesto contra o vendedor.',
                'alternativa' => ['Enquanto isso, a ficha Posso comprar? confere o imóvel e o vendedor hoje.', 'Ver Posso comprar?', 'posso-comprar'],
                'nao_e' => ['Não impede que algo aconteça: avisa a tempo de você agir.'],
                'fontes' => ['Registro de Imóveis', 'Tribunais', 'Cartórios de protesto'],
                'exemplo' => [
                    'tom' => 'verde', 'carimbo' => 'Vigiando', 'data' => 'desde 03/12/2026',
                    'meta' => 'Escritura marcada para 18/12/2026',
                    'linhas' => [
                        ['verde', 'Matrícula no início', 'Conferida em 03/12', 'Verde'],
                        ['verde', 'Processos do vendedor', 'Nenhum novo', 'Verde'],
                        ['verde', 'Protestos do vendedor', 'Nenhum novo', 'Verde'],
                        ['info', 'Matrícula na véspera', 'Agendada para 17/12', 'Agendada'],
                    ],
                    'caixa' => ['info', 'Se algo mudar', 'Você recebe o aviso por e-mail e WhatsApp, com o que apareceu.'],
                ],
                'tempo' => [
                    ['03/12', 'Sinal pago', 'Matrícula conferida pela primeira vez.', 'verde'],
                    ['04/12', 'Vigia ligada', 'Processos e protestos do vendedor acompanhados.', 'verde'],
                    ['11/12', 'Aviso: novo processo', 'Você recebe por e-mail e WhatsApp, com o que apareceu.', 'amarelo'],
                    ['17/12', 'Véspera', 'Matrícula conferida de novo.', 'verde'],
                    ['18/12', 'Escritura', 'Relatório final em mãos antes de assinar.', 'verde'],
                ],
                'faq' => [
                    ['Por que vigiar até a escritura?', 'Entre o sinal e a assinatura podem passar semanas. Um processo novo contra o vendedor nesse período pode alcançar o imóvel.'],
                    ['O que é conferido?', 'Toda semana, os processos no Tribunal de Justiça do estado do imóvel e na Justiça Federal da região, pelo CPF ou CNPJ de quem vende, e os protestos em todo o país. A matrícula é conferida no início e na véspera da escritura.'],
                    ['A busca acha todo processo?', 'Ela acha o que os tribunais mostram pelo CPF ou CNPJ. O relatório final diz o que foi conferido em cada semana e o que não respondeu, que repetimos no dia seguinte.'],
                    ['Por que às vezes sai uma matrícula só?', 'O cartório não aceita pedir a mesma matrícula de novo em menos de 7 dias. Se a escritura estiver perto demais, vale a matrícula do início e você paga uma só.'],
                    ['Como chegam os avisos?', 'Por e-mail e, se você informar o celular, pelo WhatsApp da OficialData, a empresa responsável pela Ficha do Imóvel.'],
                    ['E se a data da escritura mudar?', 'Fale com a gente: a data pode mudar até 60 dias depois do pedido.'],
                ],
            ],
        ];
    }

    /** Trecho de documento com o marca-texto: escapa tudo e só então abre `[[...]]` em `<mark>`. */
    public static function documento(string $texto): string
    {
        return (string) preg_replace('/\[\[(.+?)\]\]/u', '<mark>$1</mark>', e($texto));
    }
}
