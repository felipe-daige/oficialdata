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
                .'processos da comarca pesquisada, não existe "certidão '.$this->natureza().' de Minas '
                .'Gerais".',
            'Você não precisa conhecer a comarca: envie `municipio` com a cidade da pessoa, qualquer um '
                .'dos 853 municípios de Minas, e a comarca competente é identificada pelo Guia Judiciário '
                .'do TJMG. A resposta devolve em `comarca` qual foi pesquisada.',
            'A origem não cobra nada. O que se paga aqui é a automação do protocolo, o acompanhamento '
                .'até a liberação, o arquivamento do PDF e o alerta antes de ele vencer.',
        ];
    }

    public function parametros(): array
    {
        return $this->comDocumentoOficial([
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
                // 🔴 Lido pelo `ExecutarConsultaController`, que recusa na PORTA antes de cobrar.
                // Sem esta linha o pedido de CPF sem nome era aceito com `202`, debitado, e morria
                // como inaplicável dentro do lote — o mesmo desfecho dos lotes #1105 em diante.
                // Nome já conhecido no cadastro da conta vale, como nas outras duas specs.
                'obrigatorio_pf' => true,
                'descricao' => 'Nome completo, como consta no documento. Vai IMPRESSO na certidão: divergência '
                    .'aqui produz um PDF com o nome errado, que o cartório de destino recusa. '
                    .'**Obrigatório quando `cpf_cnpj` é um CPF**, a chamada sem ele é recusada com `422`, '
                    .'sem cobrança.',
                'exemplo' => 'MARIA DE SOUZA LIMA',
            ],
            // 🔴 `municipio` vem ANTES e é o caminho recomendado (2026-11-11): o integrador tem a
            // cidade da pessoa, não o id interno do RUPE. A doc dizia "só sede de comarca", falso
            // desde 2026-08-28 (`ComarcaTjmg::resolver` cobre os 853 municípios), e foi o que levou
            // a LM Corretora a pedir uma lista de comarcas que ela não precisa.
            [
                'nome' => 'municipio',
                'tipo' => 'string',
                'obrigatorio' => false,
                'descricao' => '**Caminho recomendado.** Cidade mineira da pessoa certificada. Aceita qualquer '
                    .'um dos 853 municípios de Minas Gerais, seja ou não sede de comarca: a comarca '
                    .'competente é identificada automaticamente (ex.: `Confins` é pesquisado na comarca de '
                    .'Pedro Leopoldo). Acentos e maiúsculas são indiferentes. Município não reconhecido é '
                    .'recusado com `code` `602`, sem cobrança. **É preciso enviar `municipio` ou `comarca_id`.**',
                'exemplo' => 'Belo Horizonte',
            ],
            [
                'nome' => 'comarca_id',
                'tipo' => 'integer',
                'obrigatorio' => false,
                'descricao' => 'Opcional e avançado: código da comarca no sistema do TJMG, para quem já o '
                    .'tem. Quando vem junto de `municipio`, prevalece. Não há lista publicada desses '
                    .'códigos porque você não precisa deles: para pesquisar em outra comarca, envie em '
                    .'`municipio` uma cidade dela.',
                'exemplo' => 24,
            ],
        ], 'o PDF da certidão emitido pelo tribunal');
    }

    public function camposResposta(): array
    {
        return $this->comDocumentoUrl([
            ['caminho' => 'status', 'tipo' => 'string', 'descricao' => '`Negativa`, `Positiva`, `Em andamento` ou `Indeterminada`. É o veredito lido do título do PDF, não um campo da origem.'],
            ['caminho' => 'nada_consta', 'tipo' => 'boolean', 'descricao' => '`true` somente quando o PDF liberado diz NEGATIVA. Pedido ainda em análise devolve `false`, ver a nota sobre 2 dias úteis.'],
            ['caminho' => 'numero_solicitacao', 'tipo' => 'string', 'descricao' => 'Protocolo no RUPE (ex.: `202608270035507109`). É por ele que o andamento é consultado, e ele existe mesmo antes de a certidão sair.', 'nulo' => true],
            ['caminho' => 'certidao_codigo', 'tipo' => 'string', 'descricao' => 'Código de autenticação impresso no PDF, para conferência no portal do tribunal.', 'nulo' => true],
            ['caminho' => 'comarca', 'tipo' => 'string', 'descricao' => 'Nome da comarca efetivamente pesquisada. Confira contra a que você pediu.', 'nulo' => true],
            ['caminho' => 'emissao_data', 'tipo' => 'date', 'descricao' => 'Data de liberação, em ISO-8601.', 'nulo' => true],
            ['caminho' => 'data_validade', 'tipo' => 'date', 'descricao' => 'Validade declarada pelo tribunal, em ISO-8601.', 'nulo' => true],
            ['caminho' => 'mensagem', 'tipo' => 'string', 'descricao' => 'Frase pronta para tela e para laudo, já com protocolo e prazo quando o pedido está em análise.'],
        ]);
    }

    public function exemploRequisicao(): array
    {
        return [
            'cpf_cnpj' => '12345678909',
            'nome' => 'MARIA DE SOUZA LIMA',
            'municipio' => 'Belo Horizonte',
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
                    'Cada POST inicia uma nova consulta, mesmo com dados iguais. Timeout de rede não prova '
                        .'que o pedido falhou; confira o histórico antes de reenviar e acompanhe o protocolo por GET.',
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
                    'A liberação PODE ser imediata, foi o que aconteceu no primeiro pedido real, liberado no '
                        .'mesmo minuto, , mas imediato não é o contrato. Trate `Em andamento` como o caminho '
                        .'normal e consulte o protocolo.',
                    'Passado o prazo de devolução sem liberação, o pedido vira "não entregue" e o valor é '
                        .'estornado. A análise é humana e a fila do tribunal não é nossa para administrar.',
                ],
            ],
            [
                'titulo' => 'Negativa não é ficha limpa histórica',
                'nivel' => 'critico',
                'paragrafos' => [
                    'O PDF cita o Provimento 355/2018: a certidão se refere apenas a FEITOS EM ANDAMENTO, '
                        .'processos ativos. Um processo encerrado no ano passado não aparece, e a certidão '
                        .'sai negativa mesmo assim.',
                    'Ler `nada_consta: true` como "nunca respondeu a processo" é o erro caro deste contrato.',
                ],
            ],
            [
                'titulo' => 'Qual comarca será pesquisada',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'Envie `municipio` e a comarca competente é identificada para qualquer um dos 853 '
                        .'municípios de Minas. Uma comarca atende vários municípios: a certidão de quem mora '
                        .'em Confins sai pela comarca de Pedro Leopoldo, e é esse nome que volta no campo '
                        .'`comarca` da resposta e impresso no PDF.',
                    'Sem `municipio` e sem `comarca_id`, ou com município que não existe em Minas, o pedido '
                        .'é recusado com `code` `602` antes de qualquer cobrança, e o `/v1/orcamento` avisa o mesmo. '
                        .'Com `municipio` aceito, o orçamento devolve em `alvo.comarca` a comarca que será '
                        .'pesquisada: confira ali, de graça, antes de protocolar. '
                        .'Chutar uma comarca entregaria um documento válido e inútil, já pago.',
                    'A certidão cobre só a comarca pesquisada. Se a pessoa morou ou atua em mais de uma '
                        .'cidade, faça um pedido por município.',
                ],
            ],
            [
                'titulo' => 'O PDF some da origem em 3 meses',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'O próprio sistema avisa: passados 90 dias o arquivo é apagado no tribunal. Nós arquivamos '
                        .'na entrega, mas depois desse prazo não existe de onde baixar de novo, guarde o seu '
                        .'também.',
                ],
            ],
        ];
    }
}
