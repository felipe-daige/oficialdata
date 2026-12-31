<?php

namespace App\Services\Api;

/**
 * CND Federal (Certidão de Débitos Relativos a Créditos Tributários Federais e à Dívida Ativa da
 * União), emitida direto no portal da Receita pelo nosso robô.
 *
 * 🔴 Entra no catálogo pelo critério da OPERAÇÃO, não do transporte (a regra do
 * {@see CatalogoApisProprias}): roda sobre a chave `cnd_federal_direta`, que é o robô (atendente
 * do CIB, Chrome logado com o e-CNPJ, mouse da tela na porta do captcha). Não há provedor por trás
 * para o cliente trocar a base URL: a revenda da InfoSimples (`cnd_federal`) responde `603` desde
 * 02/12/2026 e, por esta rota, NUNCA é chamada. Mesmo desenho da `cnd-municipal-direta`.
 *
 * ✅ **ABERTA em 23/12/2026, a pedido do Felipe.** A prova é a do alvo próprio, em produção, pelo
 * mesmo caminho que esta rota executa: `consulta:smoke-fonte cnd_federal_direta` no CNPJ da casa,
 * duas vezes seguidas (02:03 e 02:05 UTC), Negativa pela 2ª via, R$ 0 de origem. Registro em
 * `docs/provedores/receita-federal/cnd-federal.md`.
 *
 * Robô parado (atendente sem batimento, gate fechado): `pronta()` falso e a chamada morre em `602`
 * sem cobrar. `integravel()` é afirmação comercial e não acompanha a saúde do robô, pelo mesmo
 * motivo escrito em {@see EspecificacaoCndEstadualPorUfBase}.
 *
 * 🔴 O PDF vai INCLUSO (`documento_url` sempre que a Receita entregou documento): a fonte não é
 * {@see \App\Services\Consultas\Contracts\FonteDocumentoOficialDaOrigem}, e marcá-la mudaria o
 * arquivamento dos outros canais que passam pela mesma chave. Cobrar o documento à parte é decisão
 * comercial, não efeito colateral desta rota.
 */
class EspecificacaoCndFederal extends EspecificacaoApiBase
{
    /** Campos do bloco que viram resposta; o resto (tentativas, URL interna de recibo) fica conosco. */
    private const CAMPOS = ['status', 'certidao_codigo', 'emissao_data', 'data_validade', 'situacao', 'nome', 'via', 'mensagem', 'consultado_em', 'documento_url'];

    public function slug(): string
    {
        return 'cnd-federal';
    }

    public function chaveFonte(): ?string
    {
        return 'cnd_federal_direta';
    }

    public function nome(): string
    {
        return 'CND Federal: Receita Federal e PGFN';
    }

    public function integravel(): bool
    {
        return true;
    }

    public function estado(): string
    {
        return self::BETA;
    }

    public function resumo(): string
    {
        return 'Certidão de débitos federais e da dívida ativa da União de um CPF ou CNPJ, direto no '
            .'portal da Receita, com o PDF oficial.';
    }

    public function descricao(): array
    {
        return [
            'Consulta o portal da Receita Federal e devolve a certidão válida do período (2ª via) ou '
                .'emite uma nova quando não há nenhuma. O documento é da Receita: PDF com código de '
                .'controle, conferível no próprio portal.',
            'A origem é pública e gratuita. O preço cobre a automação, o desafio anti-robô e o '
                .'arquivamento do PDF, não o dado.',
            '🔴 "Positiva com efeitos de negativa" é situação REGULAR: há débito, mas com exigibilidade '
                .'suspensa ou garantido. Só a "Positiva" pura acusa débito exigível.',
        ];
    }

    protected function jurisdicao(): array
    {
        return ['BR'];
    }

    protected function nomeOrgao(): string
    {
        return 'Receita Federal do Brasil e Procuradoria-Geral da Fazenda Nacional';
    }

    protected function siteOrgao(): ?string
    {
        return 'https://servicos.receitafederal.gov.br/servico/certidoes';
    }

    /**
     * Latência medida pela base; o teto por hora e o timeout são do robô, não estimativa:
     * o freio do atendente (`freioCertidoes`, 30 emissões por hora) e a espera da fila
     * (`rpa.rfb_certidoes.espera`).
     */
    public function limites(): array
    {
        return [
            'teto_hora' => 30,
            'timeout_maximo_s' => (int) config('rpa.rfb_certidoes.espera', 170),
        ] + parent::limites();
    }

    public function parametros(): array
    {
        return [
            [
                'nome' => 'cpf_cnpj',
                'tipo' => 'string',
                'obrigatorio' => true,
                'descricao' => 'CPF (11 dígitos) ou CNPJ (14 dígitos) do contribuinte. Com ou sem máscara; o '
                    .'tipo de pessoa é deduzido pelo tamanho.',
                'exemplo' => '12345678000190',
            ],
            [
                'nome' => 'birthdate',
                'tipo' => 'date',
                'obrigatorio' => false,
                'descricao' => 'Data de nascimento do titular, no formato AAAA-MM-DD. OBRIGATÓRIA para CPF: a '
                    .'Receita não emite a certidão de pessoa física sem ela. Sem ela, um CPF é recusado sem cobrar.',
                'exemplo' => '1980-05-17',
            ],
        ];
    }

    public function camposResposta(): array
    {
        return [
            ['caminho' => 'status', 'tipo' => 'string', 'descricao' => '`Negativa`, `Positiva com efeitos de negativa`, `Positiva` ou `INDETERMINADO` (a Receita não emitiu pela internet; isso NÃO indica débito).'],
            ['caminho' => 'certidao_codigo', 'tipo' => 'string', 'descricao' => 'Código de controle da certidão, conferível no portal da Receita.', 'nulo' => true],
            ['caminho' => 'emissao_data', 'tipo' => 'date', 'descricao' => 'Emissão, em ISO-8601.', 'nulo' => true],
            ['caminho' => 'data_validade', 'tipo' => 'date', 'descricao' => 'Validade, em ISO-8601 (180 dias da emissão).', 'nulo' => true],
            ['caminho' => 'situacao', 'tipo' => 'string', 'descricao' => 'Situação da certidão no portal (ex.: `Válida`).', 'nulo' => true],
            ['caminho' => 'nome', 'tipo' => 'string', 'descricao' => 'Nome do contribuinte como consta na Receita.', 'nulo' => true],
            ['caminho' => 'via', 'tipo' => 'string', 'descricao' => '`segunda-via` (a certidão do período já existia) ou `emissao` (emitimos uma nova na Receita).', 'nulo' => true],
            ['caminho' => 'mensagem', 'tipo' => 'string', 'descricao' => 'Frase da Receita ou nossa, pronta para tela e laudo.', 'nulo' => true],
            ['caminho' => 'consultado_em', 'tipo' => 'datetime', 'descricao' => 'Quando consultamos a Receita, em ISO-8601.', 'nulo' => true],
            ['caminho' => 'documento_url', 'tipo' => 'string (URL)', 'descricao' => '🔴 A ENTREGA: o PDF oficial da Receita, que arquivamos. Autentica com o mesmo Bearer e não expira. Incluso no preço.', 'nulo' => true],
        ];
    }

    public function exemploRequisicao(): array
    {
        return ['cpf_cnpj' => '12345678000190'];
    }

    public function exemploResposta(): array
    {
        return [
            'code' => 202,
            'code_message' => 'Consulta aceita.',
            'header' => ['billable' => true, 'price' => \App\Support\Api\FaixaPrecoApi::precoDe('cnd_federal_direta'), 'api_version' => 'v1'],
            'data_count' => 1,
            'data' => [[
                'protocolo' => '4711',
                'estado' => 'processando',
                'consultar_em' => '/v1/consultas/4711',
                'intervalo_consulta_segundos' => 30,
            ]],
            'site_receipts' => [],
            'errors' => [],
        ];
    }

    public function exemploConcluido(): ?array
    {
        return [
            'status' => 'Negativa',
            'certidao_codigo' => 'BD31.E220.FC38.D92C',
            'emissao_data' => '2026-12-22',
            'data_validade' => '2027-06-20',
            'situacao' => 'Válida',
            'nome' => 'EMPRESA EXEMPLO LTDA',
            'via' => 'segunda-via',
            'consultado_em' => '2026-12-23T02:03:33-03:00',
            'documento_url' => 'https://api.oficialdata.com.br/v1/consultas/4711/documento',
        ];
    }

    /** Bloco do motor → resposta: só os campos publicados, nunca tentativas nem recibo interno. */
    public function projetarResposta(array $dados): array
    {
        return array_intersect_key($dados, array_flip(self::CAMPOS));
    }

    public function notas(): array
    {
        return [
            [
                'titulo' => '"INDETERMINADO" não é débito',
                'nivel' => 'critico',
                'paragrafos' => [
                    'Quando a Receita responde que as informações disponíveis são insuficientes para emitir pela '
                        .'internet, o `status` é `INDETERMINADO`, com a frase dela em `mensagem`. É resposta da '
                        .'Receita sobre o contribuinte, e é cobrada, mas não diz que há débito: a emissão '
                        .'precisa ser feita no e-CAC ou numa unidade da Receita.',
                    '"Positiva com efeitos de negativa" é regular. Ler `status != Negativa` como "tem dívida" '
                        .'reprova um contribuinte regular num parecer.',
                ],
            ],
            [
                'titulo' => 'A resposta é 202: a certidão roda na fila',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'O `POST` responde `202` com `data[0].protocolo` na hora. Consulte `GET /v1/consultas/{protocolo}` '
                        .'a cada poucos segundos: ele NÃO cobra e não fala com a Receita.',
                    'Quando a Receita não deixa o robô entrar (desafio anti-robô recusado, portal fora), a resposta '
                        .'é um `6xx` de falha transitória e o valor volta ao saldo. Nada é dito sobre o contribuinte.',
                ],
            ],
            [
                'titulo' => 'CPF exige a data de nascimento',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'A Receita só emite a certidão de pessoa física com a data de nascimento do titular. Envie '
                        .'`birthdate` (AAAA-MM-DD); sem ela, o CPF é recusado na entrada, sem cobrar.',
                ],
            ],
        ];
    }
}
