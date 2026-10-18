<?php

namespace App\Services\Api;

/**
 * Certidão judicial do TJMG (RUPE) — base das duas naturezas, como a `CertidaoTjmgFonte`.
 *
 * Alvo 2 do RPA e o primeiro que não é o ONR. Origem GRATUITA: o preço ao cliente paga a
 * automação, o arquivamento e o alerta de vencimento — não o dado.
 *
 * Contrato medido e citações da cartilha da Corregedoria:
 * `docs/verticais/advocacia/certidao-tjmg-rupe.md`.
 */
abstract class EspecificacaoCertidaoTjmg extends EspecificacaoApiBase
{
    /** `cível` ou `criminal`, no texto corrido da doc. */
    abstract protected function natureza(): string;

    protected function jurisdicao(): array
    {
        return ['MG'];
    }

    public function descricao(): array
    {
        return [
            'Solicita ao TJMG, pelo sistema RUPE, a certidão '.$this->natureza().' de 1ª instância de '
                .'uma pessoa física ou jurídica, e devolve o PDF oficial do tribunal com brasão e código '
                .'de autenticação.',
            '🔴 A certidão é POR COMARCA, não estadual. O próprio documento diz que abrange apenas os '
                .'processos da comarca pesquisada — não existe "certidão '.$this->natureza().' de Minas '
                .'Gerais". A comarca é parâmetro, como a UF na CND Estadual.',
            'A origem não cobra nada. O que se paga aqui é a automação do protocolo, o acompanhamento '
                .'até a liberação, o arquivamento do PDF e o alerta antes de ele vencer.',
        ];
    }

    public function parametros(): array
    {
        return [
            [
                'nome' => 'cpf_cnpj',
                'tipo' => 'string',
                'obrigatorio' => true,
                'descricao' => 'CPF (11 dígitos) ou CNPJ (14 dígitos) da pessoa certificada. Com ou sem máscara.',
                'exemplo' => '12345678909',
            ],
            [
                'nome' => 'nome',
                'tipo' => 'string',
                'obrigatorio' => true,
                'descricao' => 'Nome completo, como consta no documento. Vai IMPRESSO na certidão: divergência '
                    .'aqui produz um PDF com o nome errado, que o cartório de destino recusa.',
                'exemplo' => 'MARIA DE SOUZA LIMA',
            ],
            [
                'nome' => 'comarca_id',
                'tipo' => 'integer',
                'obrigatorio' => false,
                'descricao' => '🔴 Comarca pesquisada. Omitido, é deduzido do município do alvo — e a dedução '
                    .'só acerta as 298 sedes de comarca. Fora delas o pedido é recusado em vez de chutar a '
                    .'comarca vizinha, que entregaria documento inútil já pago.',
                'exemplo' => 24,
            ],
            [
                'nome' => 'municipio',
                'tipo' => 'string',
                'obrigatorio' => false,
                'descricao' => 'Município do alvo, usado para deduzir a comarca quando `comarca_id` não vem.',
                'exemplo' => 'Belo Horizonte',
            ],
        ];
    }

    public function camposResposta(): array
    {
        return [
            ['caminho' => 'status', 'tipo' => 'string', 'descricao' => '`Negativa`, `Positiva`, `Em andamento` ou `Indeterminada`. É o veredito lido do título do PDF, não um campo da origem.'],
            ['caminho' => 'nada_consta', 'tipo' => 'boolean', 'descricao' => '`true` somente quando o PDF liberado diz NEGATIVA. Pedido ainda em análise devolve `false` — ver a nota sobre 2 dias úteis.'],
            ['caminho' => 'numero_solicitacao', 'tipo' => 'string', 'descricao' => 'Protocolo no RUPE (ex.: `202608270035507109`). É por ele que o andamento é consultado, e ele existe mesmo antes de a certidão sair.', 'nulo' => true],
            ['caminho' => 'certidao_codigo', 'tipo' => 'string', 'descricao' => 'Código de autenticação impresso no PDF, para conferência no portal do tribunal.', 'nulo' => true],
            ['caminho' => 'comarca', 'tipo' => 'string', 'descricao' => 'Nome da comarca efetivamente pesquisada. Confira contra a que você pediu.', 'nulo' => true],
            ['caminho' => 'emissao_data', 'tipo' => 'date', 'descricao' => 'Data de liberação, em ISO-8601.', 'nulo' => true],
            ['caminho' => 'data_validade', 'tipo' => 'date', 'descricao' => 'Validade declarada pelo tribunal, em ISO-8601.', 'nulo' => true],
            ['caminho' => 'mensagem', 'tipo' => 'string', 'descricao' => 'Frase pronta para tela e para laudo, já com protocolo e prazo quando o pedido está em análise.'],
        ];
    }

    public function exemploRequisicao(): array
    {
        return [
            'cpf_cnpj' => '12345678909',
            'nome' => 'MARIA DE SOUZA LIMA',
            'comarca_id' => 24,
        ];
    }

    public function notas(): array
    {
        return [
            [
                'titulo' => 'Protocolar é um ATO, e não tem desfazer',
                'nivel' => 'critico',
                'paragrafos' => [
                    'Cada chamada abre uma solicitação real num tribunal, assinada em nome de uma pessoa '
                        .'nossa, e põe um servidor público a trabalhar. Não existe cancelar.',
                    'A proteção contra repetição fica no servidor. Token e os mesmos dados reaproveitam '
                        .'o pedido por '.(int) config('api.idempotencia.janela_horas', 24).' horas. '
                        .'Timeout de rede não prova que o pedido falhou; acompanhe o protocolo por GET. '
                        .'`Idempotency-Key` é opcional para distinguir uma nova solicitação no intervalo.',
                    'Há teto diário nosso, além do freio do tribunal: serviço público gratuito com trabalho '
                        .'humano atrás não se consome em rajada.',
                ],
            ],
            [
                'titulo' => 'São 2 DIAS ÚTEIS, não 48 horas',
                'nivel' => 'critico',
                'paragrafos' => [
                    'O prazo é o que a cartilha da Corregedoria manda o sistema calcular, e ele corre em dias '
                        .'úteis: pedido de sexta vence na terça. Prometer "48h" ao seu cliente seria errado em '
                        .'qualquer dia de semana.',
                    'A liberação PODE ser imediata — foi o que aconteceu no primeiro pedido real, liberado no '
                        .'mesmo minuto —, mas imediato não é o contrato. Trate `Em andamento` como o caminho '
                        .'normal e consulte o protocolo.',
                    'Passado o prazo de devolução sem liberação, o pedido vira "não entregue" e o valor é '
                        .'estornado. A análise é humana e a fila do tribunal não é nossa para administrar.',
                ],
            ],
            [
                'titulo' => 'Negativa não é ficha limpa histórica',
                'nivel' => 'critico',
                'paragrafos' => [
                    'O PDF cita o Provimento 355/2018: a certidão se refere apenas a FEITOS EM ANDAMENTO — '
                        .'processos ativos. Um processo encerrado no ano passado não aparece, e a certidão '
                        .'sai negativa mesmo assim.',
                    'Ler `nada_consta: true` como "nunca respondeu a processo" é o erro caro deste contrato.',
                ],
            ],
            [
                'titulo' => 'Comarca errada é dinheiro no lixo',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'A dedução automática só cobre os 298 municípios que são SEDE de comarca. Fora deles, o '
                        .'pedido é recusado sem cobrar — de propósito. Chutar a comarca mais próxima '
                        .'entregaria um documento válido e inútil, já pago.',
                    'Se você sabe a comarca, mande `comarca_id`. É o único jeito de garantir a que você quer.',
                ],
            ],
            [
                'titulo' => 'O PDF some da origem em 3 meses',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'O próprio sistema avisa: passados 90 dias o arquivo é apagado no tribunal. Nós arquivamos '
                        .'na entrega, mas depois desse prazo não existe de onde baixar de novo — guarde o seu '
                        .'também.',
                ],
            ],
        ];
    }
}
