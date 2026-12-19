<?php

namespace App\Support\Ficha;

use App\Services\Api\DocumentosPessoaApi;

/**
 * Textos da página de cada consulta avulsa (`/documentos/{slug}`), no desenho aprovado em 09/12/2026.
 * O nome, a descrição e o prazo continuam em `DocumentosFicha`; a cobertura, em `CoberturaFicha`.
 * Exemplos são ilustrativos e a página diz isso.
 */
final class DocumentosFichaPagina
{
    /** Ordem e grupos do catálogo. */
    public const GRUPOS = [
        'Matrícula e certidões' => ['matricula', 'leitura-matricula', 'inteiro-teor', 'certidao-onus', 'certidao-propriedade', 'outras-certidoes'],
        'Pesquisas de imóveis' => ['pesquisa-previa', 'pesquisa-nacional', 'pesquisa-qualificada', 'quem-foi-dono'],
        'Registro, monitor e IPTU' => ['protocolo-eletronico', 'monitor-registral', 'certidao-iptu'],
        // Consultas avulsas de pessoa (11/12/2026): só aparecem as que têm preço nas opções da API (`DocumentosFicha::vende`).
        'Consultas da pessoa' => ['certidao-trabalhista', 'certidao-civel-tj', 'certidao-justica-federal', 'protestos', 'debitos-federais', 'dividas', 'sancoes', 'processos', 'endereco-recente', 'contatos-enderecos', 'endereco-completo', 'cpf-pelo-nome', 'empresas-socio'],
    ];

    /** Um ícone por consulta no catálogo do início (nomes de `ficha.partials.icone`), sem repetir. */
    public const ICONES = [
        'matricula' => 'olho', 'leitura-matricula' => 'lupa', 'inteiro-teor' => 'certificado', 'certidao-onus' => 'cadeado',
        'certidao-propriedade' => 'casa', 'outras-certidoes' => 'pasta',
        'pesquisa-previa' => 'lupa-lista', 'pesquisa-nacional' => 'mapa', 'pesquisa-qualificada' => 'escudo',
        'quem-foi-dono' => 'historico',
        'protocolo-eletronico' => 'enviar', 'monitor-registral' => 'sino', 'certidao-iptu' => 'recibo',
        'certidao-trabalhista' => 'predio', 'certidao-civel-tj' => 'balanca', 'certidao-justica-federal' => 'livro',
        'protestos' => 'alerta', 'debitos-federais' => 'dinheiro', 'dividas' => 'porcento', 'empresas-socio' => 'maleta', 'sancoes' => 'triangulo', 'processos' => 'lista',
        'endereco-recente' => 'alfinete', 'contatos-enderecos' => 'telefone', 'endereco-completo' => 'alvo', 'cpf-pelo-nome' => 'perfil',
    ];

    /** Abas do catálogo no celular (nome curto e ícone de cada grupo). */
    public const ABAS = [
        'Matrícula e certidões' => ['Matrícula', 'documento'],
        'Pesquisas de imóveis' => ['Pesquisas', 'lupa'],
        'Registro, monitor e IPTU' => ['Registro e IPTU', 'relogio'],
        'Consultas da pessoa' => ['Pessoa', 'perfil'],
    ];

    /** Nome curto de cada consulta no catálogo do início: cabe embaixo do ícone, no celular. O nome inteiro fica na página. */
    public const ROTULOS = [
        'matricula' => 'Matrícula', 'leitura-matricula' => 'Já tenho a matrícula', 'inteiro-teor' => 'Inteiro teor', 'certidao-onus' => 'Ônus e alienações',
        'certidao-propriedade' => 'Propriedade', 'outras-certidoes' => 'Outras certidões',
        'pesquisa-previa' => 'Pesquisa prévia', 'pesquisa-nacional' => 'Brasil inteiro', 'pesquisa-qualificada' => 'Pesquisa qualificada',
        'quem-foi-dono' => 'Donos anteriores',
        'protocolo-eletronico' => 'Registro da escritura', 'monitor-registral' => 'Monitor da matrícula', 'certidao-iptu' => 'Certidão de IPTU',
        'certidao-trabalhista' => 'Trabalhista', 'certidao-civel-tj' => 'Certidão cível', 'certidao-justica-federal' => 'Justiça Federal',
        'protestos' => 'Protestos', 'debitos-federais' => 'Débitos federais', 'dividas' => 'Dívidas', 'empresas-socio' => 'Empresas', 'sancoes' => 'Sanções', 'processos' => 'Processos',
        'endereco-recente' => 'Endereço recente', 'contatos-enderecos' => 'Contatos', 'endereco-completo' => 'Localização completa', 'cpf-pelo-nome' => 'CPF pelo nome',
    ];

    /** Prazo curto de cada consulta, no cartão da conta (/app/certidoes). O prazo inteiro fica no resumo. */
    public const PRAZOS = [
        'matricula' => 'Minutos', 'leitura-matricula' => 'Minutos', 'inteiro-teor' => 'Até 4 h úteis', 'certidao-onus' => 'Até 5 dias úteis',
        'certidao-propriedade' => 'Até 5 dias úteis', 'outras-certidoes' => 'Até 5 dias úteis',
        'pesquisa-previa' => 'Minutos', 'pesquisa-nacional' => 'Minutos', 'pesquisa-qualificada' => 'Até 5 dias úteis',
        'quem-foi-dono' => 'Orçamento em 3 dias', 'protocolo-eletronico' => 'Dias úteis', 'monitor-registral' => '30 dias',
        'certidao-iptu' => 'Minutos',
        'certidao-trabalhista' => 'Minutos', 'certidao-civel-tj' => 'Minutos a horas', 'certidao-justica-federal' => 'Minutos a horas',
        'protestos' => 'Minutos', 'debitos-federais' => 'Minutos', 'dividas' => 'Minutos', 'empresas-socio' => 'Minutos', 'sancoes' => 'Minutos', 'processos' => 'Cerca de 30 min',
        'endereco-recente' => 'Minutos', 'contatos-enderecos' => 'Minutos', 'endereco-completo' => 'Minutos', 'cpf-pelo-nome' => 'Minutos',
    ];

    private const RI = 'Cartório de registro de imóveis, pelo sistema oficial dos cartórios.';

    private const MATRICULA = ['O número da matrícula', 'O número e a cidade do cartório'];

    private const PESSOA = ['O CPF ou CNPJ da pessoa', 'O estado da busca'];

    private const ESCRITURA = 'Para a escritura, o tabelião costuma aceitar certidão emitida há até 30 dias.';

    /** O que a consulta de pessoa pede no formulário. */
    private const DA_PESSOA = ['Nome e CPF ou CNPJ da pessoa', 'A data de nascimento, se for pessoa física', 'O estado da consulta'];

    /** Consultas nacionais sem seleção de estado. */
    private const DA_PESSOA_NACIONAL = ['Nome e CPF ou CNPJ da pessoa', 'A data de nascimento, se for pessoa física'];

    /** Localizar pessoa pelo CPF. */
    private const DE_LOCALIZAR = ['Nome e CPF da pessoa', 'O motivo da consulta', 'Uma conta com o e-mail confirmado'];

    private const SEM_CADASTRO = 'O preço aparece antes do Pix. Se a base não tiver cadastro da pessoa, a consulta é cobrada mesmo assim.';

    private const TRAZ_VENDEDOR = 'a matrícula explicada e a situação do vendedor.';

    private const CPF_EXEMPLO = 'CPF ***.482.117-**';

    /**
     * @return array{grupo: string, curto: string, entrega: string, recebe: list<string>, exemplo: list<array{0: string, 1: string}>, usos: list<string>, precisa: list<string>, fonte: string, validade: ?string, ficha: ?string, traz: ?string, nota: ?string}
     */
    public static function de(string $slug): array
    {
        $p = self::paginas()[$slug] ?? throw new \InvalidArgumentException("Consulta sem página: {$slug}");
        $grupo = array_key_first(array_filter(self::GRUPOS, fn (array $s) => in_array($slug, $s, true)));

        return $p + ['grupo' => $grupo, 'fonte' => self::RI, 'validade' => null, 'ficha' => null, 'traz' => null, 'nota' => null];
    }

    /** @return array<string, array<string, mixed>> */
    private static function paginas(): array
    {
        return [
            'matricula' => [
                'curto' => 'A matrícula em PDF e explicada.',
                'entrega' => 'A matrícula em PDF, explicada',
                'recebe' => ['Explicada: quem é dono, penhoras e o que olhar', 'O texto completo da matrícula', 'Se estiver ilegível, vem só o PDF', 'Sem fé pública: serve para ler, não para a escritura'],
                'exemplo' => [['Matrícula', '48.213, 4º RI de São Paulo'], ['Dono atual', 'José Exemplo da Silva'], ['Último ato', 'Hipoteca cancelada em 2023'], ['Páginas', '4']],
                'usos' => ['Ver quem é o dono antes de visitar ou captar o imóvel.', 'Conferir penhora, hipoteca ou financiamento antes da proposta.', 'Ler o histórico do imóvel antes de pedir a certidão.'],
                'precisa' => self::MATRICULA, 'ficha' => 'posso-comprar', 'traz' => 'a matrícula explicada e a situação do vendedor.',
            ],
            'leitura-matricula' => [
                'curto' => 'Você envia o PDF e recebe explicado.',
                'entrega' => 'A matrícula explicada, nesta tela',
                'recebe' => ['Explicada: quem é dono, penhoras e o que olhar', 'Cada item com o ato, para conferir no PDF', 'Se o PDF estiver ilegível, o valor volta inteiro'],
                'exemplo' => [['Dono atual', 'Maria Souza Prado, 100%'], ['Em vigor', 'Penhora do Banco Exemplo (Av.5)'], ['Já cancelado', 'Hipoteca de 2015'], ['Pronta em', 'Cerca de 2 minutos']],
                'usos' => ['Entender a matrícula que o cliente mandou antes da visita.', 'Conferir penhora, hipoteca ou financiamento antes da proposta.', 'Explicar ao comprador o que o documento diz.'],
                'precisa' => ['O PDF da matrícula ou da certidão de inteiro teor, com até 40 páginas'],
                'fonte' => 'Leitura automática da Ficha sobre o PDF que você envia. Não fala com o cartório.',
                'nota' => 'Preço fechado. Sem cartório.',
                'ficha' => 'posso-comprar', 'traz' => 'a matrícula explicada e a situação do vendedor.',
            ],
            'inteiro-teor' => [
                'curto' => 'A matrícula com fé pública, a que a escritura pede, e explicada.',
                'entrega' => 'A certidão em PDF, explicada',
                'recebe' => ['Com fé pública', 'Aceita pelo tabelião na escritura', 'Explicada: quem é dono, penhoras e o que olhar', 'Se estiver ilegível, vem só o PDF'],
                'exemplo' => [['Certidão', 'Inteiro teor'], ['Matrícula', '48.213, 4º RI de São Paulo'], ['Emitida em', '09/12/2026'], ['Assinatura', 'Digital, do cartório']],
                'usos' => ['Levar ao tabelião na escritura.', 'Instruir o financiamento no banco.', 'Juntar em processo, inventário ou partilha.'],
                'precisa' => self::MATRICULA, 'validade' => self::ESCRITURA, 'ficha' => 'kit-da-escritura', 'traz' => 'o inteiro teor e as certidões do vendedor.',
            ],
            'certidao-onus' => [
                'curto' => 'Penhora, hipoteca ou outra garantia registrada.',
                'entrega' => 'A certidão em PDF',
                'recebe' => ['Com fé pública', 'Penhora, hipoteca e outras garantias'],
                'exemplo' => [['Penhora', 'Nada consta'], ['Hipoteca', 'Cancelada em 2023'], ['Alienação fiduciária', 'Nada consta']],
                'usos' => ['Confirmar que o imóvel está livre antes do sinal.', 'Atender o pedido do banco no financiamento.', 'Levar ao tabelião junto com a matrícula.'],
                'precisa' => self::MATRICULA, 'validade' => self::ESCRITURA, 'ficha' => 'posso-comprar', 'traz' => 'os ônus da matrícula explicados e a situação do vendedor.',
            ],
            'certidao-propriedade' => [
                'curto' => 'Se a pessoa tem imóvel registrado no cartório.',
                'entrega' => 'A certidão em PDF',
                'recebe' => ['Com fé pública', 'A resposta do cartório escolhido'],
                'exemplo' => [['Pessoa', 'CPF ***.482.117-**'], ['Cartório', '2º RI de Campinas'], ['Resultado', 'Consta 1 imóvel']],
                'usos' => ['Provar que a pessoa tem, ou não tem, imóvel no cartório.', 'Instruir inventário, divórcio ou partilha.', 'Atender programa habitacional que pede a certidão negativa.'],
                'precisa' => ['Nome e CPF ou CNPJ da pessoa', 'O cartório que vai responder'],
            ],
            'outras-certidoes' => [
                'curto' => 'Vintenária, pacto antenupcial, convenção e outras.',
                'entrega' => 'A certidão escolhida, em PDF',
                'recebe' => ['Com fé pública', 'O tipo que você escolher'],
                'exemplo' => [['Tipo', 'Vintenária'], ['Matrícula', '17.902, 1º RI de Belo Horizonte'], ['Período', 'Os últimos 20 anos de registros']],
                'usos' => ['Cadeia de 20 anos para usucapião e regularização.', 'Pacto antenupcial para saber o regime de bens.', 'Convenção de condomínio antes de comprar ou alugar.'],
                'precisa' => ['O tipo de certidão', 'O número da matrícula ou os dados que o tipo pede'],
            ],
            'pesquisa-previa' => [
                'curto' => 'Em quais cartórios de um estado o CPF ou CNPJ aparece.',
                'entrega' => 'A lista de cartórios',
                'recebe' => ['Os cartórios onde a pessoa aparece', 'Indício, não prova de propriedade'],
                'exemplo' => [['2º RI de Campinas', '1 indício'], ['1º RI de Santos', '2 indícios'], ['Demais cartórios de SP', 'Nada encontrado']],
                'usos' => ['Achar imóveis de um devedor antes da cobrança.', 'Preparar penhora ou acordo com dados do cartório.', 'Conhecer o patrimônio antes de negociar.'],
                'precisa' => self::PESSOA, 'ficha' => 'imoveis-da-pessoa', 'traz' => 'a busca nos cartórios e nos cadastros de bens da União.',
            ],
            'pesquisa-nacional' => [
                'curto' => 'A mesma busca em vários estados, num pedido.',
                'entrega' => 'A lista de cartórios por estado',
                'recebe' => ['Vários estados num pedido', 'Indício, não prova de propriedade'],
                'exemplo' => [['São Paulo', '3 indícios'], ['Minas Gerais', '1 indício'], ['Rio de Janeiro e Paraná', 'Nada encontrado']],
                'usos' => ['Buscar quando você não sabe onde a pessoa tem imóvel.', 'Mapear o patrimônio de uma empresa com filiais.', 'Começar uma investigação patrimonial de uma vez.'],
                'precisa' => ['O CPF ou CNPJ da pessoa', 'Os estados da busca'], 'ficha' => 'imoveis-da-pessoa', 'traz' => 'a busca nos cartórios e nos cadastros de bens da União.',
            ],
            'pesquisa-qualificada' => [
                'curto' => 'Confirma os imóveis da pessoa nos cartórios escolhidos.',
                'entrega' => 'A resposta de cada cartório',
                'recebe' => ['Os imóveis registrados em nome da pessoa', 'Nos cartórios que você escolher'],
                'exemplo' => [['2º RI de Campinas', 'Matrícula 102.330'], ['1º RI de Santos', 'Matrículas 8.411 e 8.412']],
                'usos' => ['Confirmar os imóveis que a pesquisa prévia apontou.', 'Saber o número de cada matrícula para pedir a certidão.', 'Juntar ao processo a resposta oficial do cartório.'],
                'precisa' => ['O CPF ou CNPJ da pessoa', 'Os cartórios que vão responder'],
            ],
            'quem-foi-dono' => [
                'curto' => 'Os donos do imóvel ao longo dos anos.',
                'entrega' => 'A lista de donos em PDF',
                'recebe' => ['Os donos ao longo dos anos', 'O valor do cartório antes de pagar'],
                'exemplo' => [['2023', 'José Exemplo da Silva'], ['2016', 'Maria Exemplo'], ['2004', 'Construtora Exemplo']],
                'usos' => ['Achar dono anterior com processo que ameace a venda.', 'Montar a cadeia de donos para usucapião ou regularização.', 'Entender por que o imóvel mudou tanto de mãos.'],
                'precisa' => self::MATRICULA, 'ficha' => 'posso-comprar', 'traz' => 'os processos dos donos anteriores recentes.',
            ],
            'protocolo-eletronico' => [
                'curto' => 'Envia a escritura ao cartório e acompanha até o registro.',
                'entrega' => 'O protocolo e o acompanhamento',
                'recebe' => ['O número da prenotação', 'Aviso de registro ou de exigência'],
                'exemplo' => [['Prenotação', 'Nº 512.330'], ['Situação', 'Em análise no cartório'], ['Próximo aviso', 'Registro ou exigência']],
                'usos' => ['Registrar a escritura sem ir ao cartório.', 'Garantir a prioridade com a prenotação no mesmo dia.', 'Saber na hora se o cartório fez alguma exigência.'],
                'precisa' => ['A escritura ou o contrato em PDF', 'O cartório do imóvel'],
                'nota' => 'O preço da prenotação aparece antes do Pix. O cartório calcula o registro depois, à parte.',
            ],
            'monitor-registral' => [
                'curto' => 'Avisa por 30 dias se a matrícula mudar.',
                'entrega' => 'Aviso por e-mail',
                'recebe' => ['30 dias de acompanhamento', 'Aviso se a matrícula mudar'],
                'exemplo' => [['Matrícula', '48.213, 4º RI de São Paulo'], ['Acompanhando até', '08/01/2027'], ['Alterações', 'Nenhuma até agora']],
                'usos' => ['Proteger o negócio entre o sinal e a escritura.', 'Saber logo se alguém penhorou o imóvel.', 'Acompanhar imóvel dado em garantia.'],
                'precisa' => self::MATRICULA, 'ficha' => 'vigia-ate-a-escritura', 'traz' => 'a matrícula e o vendedor acompanhados até a escritura.',
            ],
            'certidao-iptu' => [
                'curto' => 'IPTU em atraso, nas cidades atendidas.',
                'entrega' => 'A certidão da prefeitura em PDF',
                'recebe' => ['A situação do IPTU', 'Sem emolumento'],
                'exemplo' => [['Inscrição', '012.345.678-9'], ['Situação', 'Sem débito'], ['Emitida por', 'Prefeitura de Sorocaba']],
                'usos' => ['Conferir dívida de IPTU antes de comprar.', 'Levar ao tabelião, que costuma pedir na escritura.', 'Cobrar o vendedor antes de assinar.'],
                'precisa' => ['A cidade do imóvel', 'A inscrição do imóvel, como no carnê'], 'fonte' => 'Prefeitura da cidade do imóvel.',
            ],
            'certidao-trabalhista' => [
                'curto' => 'Dívida reconhecida na Justiça do Trabalho.',
                'entrega' => 'A certidão em PDF',
                'recebe' => ['A certidão do Tribunal Superior do Trabalho, com um laudo que explica o resultado', 'Negativa ou positiva, para pessoa ou empresa'],
                'exemplo' => [['Pessoa', self::CPF_EXEMPLO], ['Certidão', 'Negativa'], ['Emitida em', '11/12/2026'], ['Validade', '180 dias']],
                'usos' => ['Conferir o vendedor antes do sinal.', 'Levar ao tabelião junto com as outras certidões.', 'Avaliar um inquilino ou um fiador.'],
                'precisa' => self::DA_PESSOA, 'fonte' => 'Tribunal Superior do Trabalho, pelo site oficial.', 'ficha' => 'posso-comprar', 'traz' => self::TRAZ_VENDEDOR,
            ],
            'certidao-civel-tj' => [
                'curto' => 'Ação cível no Tribunal de Justiça do estado.',
                'entrega' => 'A certidão em PDF',
                'recebe' => ['A certidão do Tribunal de Justiça do estado escolhido, com um laudo que explica o resultado', 'Cobranças, execuções e outras ações cíveis'],
                'exemplo' => [['Tribunal', 'Tribunal de Justiça de Minas Gerais'], ['Pessoa', self::CPF_EXEMPLO], ['Resultado', 'Nada consta']],
                'usos' => ['Saber se o vendedor responde a cobrança ou execução.', 'Juntar à documentação da escritura.', 'Avaliar um inquilino ou um fiador.'],
                'precisa' => self::DA_PESSOA, 'fonte' => 'Tribunal de Justiça do estado escolhido, pelo site oficial.', 'ficha' => 'posso-comprar', 'traz' => self::TRAZ_VENDEDOR,
            ],
            'certidao-justica-federal' => [
                'curto' => 'Ação na Justiça Federal, como execução fiscal.',
                'entrega' => 'A certidão em PDF',
                'recebe' => ['A certidão unificada da Justiça Federal e um laudo com o resultado por região', 'Ações contra a pessoa, inclusive da União'],
                'exemplo' => [['Abrangência', 'Nacional'], ['Pessoa', self::CPF_EXEMPLO], ['Resultado', 'Nada consta']],
                'usos' => ['Ver se há execução fiscal da União contra o vendedor.', 'Juntar à documentação da escritura.', 'Conferir uma empresa antes do contrato.'],
                'precisa' => self::DA_PESSOA_NACIONAL, 'fonte' => 'Conselho da Justiça Federal (CJF). A consulta abrange todas as regiões e pode ter resultado parcial.', 'ficha' => 'posso-comprar',
                'traz' => self::TRAZ_VENDEDOR,
            ],
            'protestos' => [
                'curto' => 'Título protestado em cartório.',
                'entrega' => 'O resultado em PDF',
                'recebe' => ['Os protestos encontrados, com cartório e data', 'Nada consta, quando não há protesto'],
                'exemplo' => [['Pessoa', self::CPF_EXEMPLO], ['Protestos', '1 título'], ['Cartório', 'Tabelionato de Protesto de Campinas'], ['Protestado em', 'Março de 2025']],
                'usos' => ['Ver se a pessoa tem dívida protestada antes do negócio.', 'Avaliar um inquilino ou um fiador.', 'Conferir uma empresa antes do contrato.'],
                'precisa' => self::DA_PESSOA_NACIONAL, 'fonte' => 'Cartórios de protesto do Brasil.', 'ficha' => 'posso-comprar', 'traz' => self::TRAZ_VENDEDOR,
            ],
            'empresas-socio' => [
                'curto' => 'Empresas em que a pessoa ou empresa aparece como sócia.',
                'entrega' => 'Participações societárias em PDF',
                'recebe' => ['Vínculos na base e saídas detectadas por mês', 'Até 8 empresas detalhadas. As demais aparecem pelo CNPJ.'],
                'exemplo' => [['Pessoa', self::CPF_EXEMPLO], ['Possível vínculo', 'Empresa Aurora'], ['Qualificação', 'Sócio']],
                'usos' => ['Conhecer as empresas ligadas ao vendedor.', 'Conferir participações antes de negociar.'],
                'precisa' => ['Nome completo e CPF ou razão social e CNPJ'],
                'fonte' => 'Receita Federal. Para CPF, a busca combina o nome e a parte do CPF publicada pela Receita. Para CNPJ, o vínculo é exato.',
                'nota' => 'A consulta é cobrada mesmo quando nenhuma empresa é encontrada. Se a base não responder, o valor é devolvido.',
            ],
            'dividas' => [
                'curto' => 'Dívida ativa e pendências no Cadin Nacional.',
                'entrega' => 'O resultado por fonte em PDF',
                'recebe' => ['Registros encontrados nas bases consultadas', 'Indicação de fontes sem resposta'],
                'exemplo' => [['Pessoa', self::CPF_EXEMPLO], ['Dívida ativa', 'Nada consta'], ['Cadin Nacional', 'Consta']],
                'usos' => ['Verificar pendências do vendedor antes da compra.', 'Conferir uma empresa antes do contrato.'],
                'precisa' => self::DA_PESSOA_NACIONAL, 'fonte' => 'PGFN e Cadin Nacional, conforme disponibilidade.', 'ficha' => 'posso-comprar', 'traz' => self::TRAZ_VENDEDOR,
            ],
            'sancoes' => [
                'curto' => 'Sanções nacionais e listas restritivas internacionais.',
                'entrega' => 'O resultado por fonte em PDF',
                'recebe' => ['Apontamentos nas bases consultadas', 'Possíveis coincidências de nome para conferir'],
                'exemplo' => [['Pessoa', self::CPF_EXEMPLO], ['CEIS', 'Nada consta'], ['ONU', 'Nada consta']],
                'usos' => ['Conferir o vendedor antes do negócio.', 'Verificar possíveis homônimos.'],
                'precisa' => self::DA_PESSOA_NACIONAL, 'fonte' => 'CEIS, CNEP, improbidade, OFAC e ONU. Para empresas, também trabalho escravo. Conforme disponibilidade.', 'ficha' => 'posso-comprar', 'traz' => self::TRAZ_VENDEDOR,
            ],
            'debitos-federais' => [
                'curto' => 'Débito com a Receita Federal ou dívida ativa da União.',
                'entrega' => 'A certidão em PDF',
                'recebe' => ['A certidão de débitos federais', 'Receita Federal e dívida ativa da União'],
                'exemplo' => [['Empresa', 'CNPJ 12.345.678/0001-**'], ['Certidão', 'Negativa'], ['Abrange', 'Receita Federal e dívida ativa da União']],
                'usos' => ['Conferir se o vendedor deve à União.', 'Juntar à documentação da escritura.', 'Conferir uma empresa antes do contrato.'],
                'precisa' => self::DA_PESSOA, 'fonte' => 'Receita Federal e Procuradoria-Geral da Fazenda Nacional, pelo site oficial.', 'ficha' => 'posso-comprar',
                'traz' => self::TRAZ_VENDEDOR,
            ],
            'processos' => [
                'curto' => 'Processos em todo o Brasil, nos tribunais que pesquisam por CPF ou CNPJ.',
                'entrega' => 'O resultado em PDF',
                'recebe' => ['A lista de processos, com número e tribunal', 'Busca em todo o Brasil, na Justiça Estadual, Federal e do Trabalho', 'No PDF, o que cada processo significa, o que fazer e todos os tribunais consultados'],
                'exemplo' => [['Tribunal de Justiça de Minas Gerais', '2 processos'], ['Justiça Federal da 6ª Região', 'Nada encontrado'], ['Último processo', 'Execução de título, 2024']],
                'usos' => ['Ver se o vendedor responde a processo que pode atingir o imóvel.', 'Conhecer o histórico de uma pessoa antes do contrato.', 'Avaliar um inquilino ou um fiador.'],
                'precisa' => self::DA_PESSOA_NACIONAL, 'fonte' => 'Os tribunais de todo o Brasil que pesquisam por CPF ou CNPJ, pelos sites oficiais. A lista está abaixo.', 'ficha' => 'posso-comprar',
                'traz' => self::TRAZ_VENDEDOR,
            ],
            DocumentosPessoaApi::ENDERECO => [
                'curto' => 'Onde a pessoa ou a empresa foi vista por último, com a data.',
                'entrega' => 'O resultado na tela e em PDF',
                'recebe' => ['O endereço mais recente da base, com a data em que foi visto', 'Outros endereços vistos perto dessa data e até 5 telefones',
                    'Aviso quando a data é antiga ou o nome não confere'],
                'exemplo' => [['Pessoa', self::CPF_EXEMPLO], ['Cidade', 'Campinas/SP'], ['Visto na base em', '12/11/2026']],
                'usos' => ['Falar com o dono do imóvel para uma proposta.', 'Mandar uma notificação ou cobrar um contrato.', 'Conferir o endereço que a pessoa informou.'],
                'precisa' => ['Nome e CPF ou CNPJ da pessoa', 'O motivo da consulta', 'Uma conta com o e-mail confirmado'],
                'fonte' => 'Quod, bureau de crédito. É base privada, não é certidão.',
                'nota' => self::SEM_CADASTRO,
                'ficha' => 'posso-comprar', 'traz' => self::TRAZ_VENDEDOR,
            ],
            DocumentosPessoaApi::CONTATOS => [
                'curto' => 'Endereços, telefones e e-mails ligados ao CPF.',
                'entrega' => 'O resultado na tela e em PDF',
                'recebe' => ['Até 10 endereços, até 10 telefones e e-mails', 'A base não diz a data nem qual é o mais recente', 'Aviso quando o nome não confere'],
                'exemplo' => [['Pessoa', self::CPF_EXEMPLO], ['Endereços', '3 encontrados'], ['Telefones', '2 encontrados']],
                'usos' => ['Falar com o dono do imóvel para uma proposta.', 'Achar outro contato quando o telefone não atende.', 'Mandar uma notificação ou cobrar um contrato.'],
                'precisa' => self::DE_LOCALIZAR, 'fonte' => 'Base privada de localização. Não é certidão.', 'nota' => self::SEM_CADASTRO,
                'ficha' => 'posso-comprar', 'traz' => self::TRAZ_VENDEDOR,
            ],
            DocumentosPessoaApi::COMPLETO => [
                'curto' => 'O endereço com data e todos os contatos, das duas bases.',
                'entrega' => 'O resultado na tela e em PDF',
                'recebe' => ['O endereço mais recente, com a data em que foi visto', 'Os outros endereços, telefones e e-mails das duas bases', 'Se uma base não responder, o valor dela volta'],
                'exemplo' => [['Pessoa', self::CPF_EXEMPLO], ['Endereço', 'Campinas/SP, visto em 12/11/2026'], ['Aparece em', 'Duas bases']],
                'usos' => ['Localizar o dono que mudou de endereço.', 'Confirmar um endereço em duas bases antes de notificar.', 'Reunir todos os contatos numa consulta só.'],
                'precisa' => self::DE_LOCALIZAR, 'fonte' => 'Quod, bureau de crédito, e base privada de localização. Não é certidão.', 'nota' => self::SEM_CADASTRO,
                'ficha' => 'posso-comprar', 'traz' => self::TRAZ_VENDEDOR,
            ],
            DocumentosPessoaApi::NOME => [
                'curto' => 'Quem tem este nome, com CPF e nascimento.',
                'entrega' => 'A lista na tela e em PDF',
                'recebe' => ['O CPF, a data de nascimento e o sexo de cada pessoa com o nome', 'Nome igual não é a mesma pessoa: você confere pelo nascimento'],
                'exemplo' => [['Nome', 'Maria Exemplo da Silva'], ['Encontradas', '2 pessoas'], ['CPF', '***.482.117-**']],
                'usos' => ['Achar o CPF do dono que aparece só pelo nome.', 'Separar pessoas com o mesmo nome.', 'Ter o CPF para pedir as outras consultas.'],
                'precisa' => ['O nome completo da pessoa', 'O motivo da consulta', 'Uma conta com o e-mail confirmado'],
                'fonte' => 'Base privada de localização. Não é certidão.', 'nota' => 'O preço aparece antes do Pix. Se a base não achar ninguém, a consulta é cobrada mesmo assim.',
                'ficha' => 'posso-comprar', 'traz' => self::TRAZ_VENDEDOR,
            ],
        ];
    }
}
