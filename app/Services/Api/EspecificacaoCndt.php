<?php

namespace App\Services\Api;

use App\Services\Consultas\Dto\CndtResultadoV1;
use App\Services\Consultas\Fontes\CndtFonte;
use App\Services\Consultas\Manifesto\ManifestoFonte;

/**
 * Certidão Negativa de Débitos Trabalhistas (CNDT), emitida direto do portal do TST pelo nosso RPA.
 *
 * 🔴 Entra no catálogo pelo critério da OPERAÇÃO, não do transporte (a regra do
 * {@see CatalogoApisProprias}): o TST **não tem API** — não há base URL para o cliente trocar e
 * obter o mesmo resultado. Nós dirigimos o robô, resolvemos o OCR da nossa conta, classificamos o
 * PDF nos três desfechos legais e arquivamos o documento. Origem gratuita: o preço paga a
 * automação e o arquivamento, não o dado.
 *
 * A doc SAI do manifesto da fonte ({@see CndtFonte::manifesto()}) — nome, órgão, jurisdição,
 * latência e o exemplo têm uma fonte só.
 *
 * Endpoint aberto em 2026-10-16 (beta), a pedido da conta 86 (imobiliária, dossiê de compra e
 * venda), no preço padrão da API (`api.preco_consulta`, R$ 0,30). 🔴 A resposta é o contrato v1 do
 * {@see CndtResultadoV1}, não o bloco da tela: {@see projetarResposta()}.
 */
class EspecificacaoCndt extends EspecificacaoApiBase
{
    public function slug(): string
    {
        return 'cndt';
    }

    public function chaveFonte(): ?string
    {
        return 'cndt';
    }

    public function nome(): string
    {
        return 'Certidão Negativa de Débitos Trabalhistas (CNDT) — TST';
    }

    /**
     * Só admin, para teste interno (Felipe, 2026-10-16): para o cliente é "em breve" — o card fica
     * na lista das que vão abrir e o endpoint responde 404. Abrir = trocar por `integravel()` true
     * e `estado()` BETA, mais `route:cache`.
     */
    public function somenteAdmin(): bool
    {
        return true;
    }

    public function resumo(): string
    {
        return 'Emite a CNDT de um CPF ou CNPJ direto do portal do TST, com o PDF oficial e a '
            .'classificação nos três desfechos legais: negativa, positiva com efeitos de negativa e positiva.';
    }

    public function descricao(): array
    {
        return [
            $this->manifesto()->descricao,
            'A emissão é GRATUITA e sem login no TST (Lei 12.440/2011, validade de 180 dias). O que '
                .'se paga aqui é a automação do captcha, a leitura e a classificação do PDF e o '
                .'arquivamento do documento — a origem apaga o arquivo depois de um tempo.',
            '🔴 "Positiva com Efeitos de Negativa" é situação REGULAR: existe débito trabalhista, mas '
                .'garantido por depósito/penhora ou com exigibilidade suspensa. Só a "Positiva" pura '
                .'acusa débito exigível. Use o campo `regular`, não `classe != NEGATIVA`.',
        ];
    }

    protected function jurisdicao(): array
    {
        return $this->manifesto()->jurisdicao; // ['BR'] — a CNDT é uma certidão nacional única
    }

    protected function nomeOrgao(): string
    {
        return $this->manifesto()->orgao;
    }

    protected function siteOrgao(): ?string
    {
        return 'https://cndt-certidao.tst.jus.br';
    }

    /**
     * Latência do manifesto (medida em smoke), não do {@see \App\Services\Api\LatenciaFonteService}:
     * a CNDT ainda não tem tráfego de API para p50/p95 próprios, e o número do manifesto é o mesmo
     * que a página do provedor publica — fonte única.
     *
     * @return array{latencia_p50_s: int|null, latencia_p95_s: int|null, teto_hora: int|null, timeout_maximo_s: int|null}
     */
    public function limites(): array
    {
        $manifesto = $this->manifesto();

        return [
            'latencia_p50_s' => $manifesto->latenciaP50Segundos,
            'latencia_p95_s' => $manifesto->latenciaP95Segundos,
            // Vazão da lane de concorrência do contêiner (fila.js, `RPA_CNDT_CONCORRENCIA`), não do
            // mutex serial — a CNDT roda em paralelo consigo mesma. Declarada conservadora; medir
            // no 1º lote real e ajustar `RPA_CNDT_TETO_HORA`.
            'teto_hora' => (int) config('rpa.cndt.teto_hora', 300),
            // Pior caso do provider: `tentativas_captcha` desafios × (desafio + OCR + emissão).
            'timeout_maximo_s' => (int) config('rpa.cndt.timeout_maximo_s', 90),
        ];
    }

    public function parametros(): array
    {
        return [
            [
                'nome' => 'cpf_cnpj',
                'tipo' => 'string',
                'obrigatorio' => true,
                'descricao' => 'CPF (11 dígitos) ou CNPJ (14 dígitos) do interessado. Com ou sem máscara; o '
                    .'tipo de pessoa é deduzido pelo tamanho.',
                'exemplo' => '19131243000197',
            ],
            [
                'nome' => 'finalidade',
                'tipo' => 'string',
                'obrigatorio' => false,
                'descricao' => 'Motivo da consulta, com no mínimo 10 caracteres. 🔴 Obrigatório na PRIMEIRA '
                    .'consulta de um CPF que ainda não está no seu cadastro (LGPD); depois disso, opcional.',
                'exemplo' => 'Due diligence do vendedor na compra do imóvel da matrícula 21916',
            ],
            [
                'nome' => 'Idempotency-Key',
                'tipo' => 'header (UUID)',
                'obrigatorio' => true,
                'descricao' => 'Identificador técnico gerado e guardado automaticamente pelo código da integração. '
                    .'Os exemplos Node.js e PHP/Laravel desta página já enviam este cabeçalho; quem usa o '
                    .'sistema não precisa criar ou copiar a chave. O mesmo pedido reutiliza o valor por até '
                    .(int) config('api.idempotencia.janela_horas', 24).' h para evitar outra consulta e cobrança. '
                    .'Uma nova emissão recebe outro identificador. Nunca use CPF/CNPJ como chave.',
                'exemplo' => 'a3f1c9e2-7b40-4c11-9d8e-2f6b5a0c1d33',
            ],
        ];
    }

    public function camposResposta(): array
    {
        return [
            ['caminho' => 'versao', 'tipo' => 'string', 'descricao' => 'Versão deste contrato de resposta (`v1`).'],
            ['caminho' => 'classe', 'tipo' => 'string', 'descricao' => '`NEGATIVA`, `POSITIVA_COM_EFEITO_NEGATIVA` ou `POSITIVA`. Lido do título do PDF.'],
            ['caminho' => 'regular', 'tipo' => 'boolean', 'descricao' => '`false` somente na `POSITIVA` pura — a positiva com efeitos de negativa é regular.'],
            ['caminho' => 'conseguiu_emitir_negativa', 'tipo' => 'boolean', 'descricao' => '`true` só quando a certidão saiu NEGATIVA.'],
            ['caminho' => 'certidao_codigo', 'tipo' => 'string', 'descricao' => 'Número da certidão no TST (ex.: `73893848/2026`), para conferência no portal.', 'nulo' => true],
            ['caminho' => 'emissao_data', 'tipo' => 'date', 'descricao' => 'Data de emissão, em ISO-8601.', 'nulo' => true],
            ['caminho' => 'data_validade', 'tipo' => 'date', 'descricao' => 'Validade (180 dias da emissão), em ISO-8601.', 'nulo' => true],
            ['caminho' => 'mensagem', 'tipo' => 'string', 'descricao' => 'Frase pronta para tela e laudo.'],
            ['caminho' => 'validador_url', 'tipo' => 'string (URL)', 'descricao' => 'Página do TST onde qualquer pessoa confere a certidão pelo `certidao_codigo`.', 'nulo' => true],
            ['caminho' => 'documento_url', 'tipo' => 'string (URL)', 'descricao' => '🔴 A ENTREGA: o PDF oficial que arquivamos. Autentica com o mesmo Bearer e NÃO expira — o TST apaga o arquivo dele depois de um tempo.', 'nulo' => true],
        ];
    }

    public function exemploRequisicao(): array
    {
        return ['cpf_cnpj' => '19131243000197'];
    }

    public function exemploResposta(): array
    {
        return [
            'code' => 202,
            'code_message' => 'Consulta aceita.',
            'header' => ['billable' => true, 'price' => (float) config('api.preco_consulta', 0.30), 'api_version' => 'v1'],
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

    /**
     * O v1 do smoke pago de 2026-09-01 (`tests/Fixtures/Consultas/cndt-v1-exemplo.json`, a fixture
     * do manifesto), entregue pela nossa URL. 🔴 Escrito aqui, não lido do arquivo: `tests/` não
     * existe no contêiner de produção, e ler a fixture derrubou o `/openapi.json` em 500
     * (2026-10-16). O teste confere que os dois continuam iguais.
     */
    public function exemploConcluido(): ?array
    {
        return [
            'versao' => 'v1',
            'classe' => 'NEGATIVA',
            'regular' => true,
            'conseguiu_emitir_negativa' => true,
            'certidao_codigo' => '73893848/2026',
            'emissao_data' => '2026-09-01',
            'data_validade' => '2027-02-28',
            'mensagem' => 'Certidão Negativa de Débitos Trabalhistas emitida.',
            'validador_url' => 'https://cndt-certidao.tst.jus.br/consultarCertidao',
            'documento_url' => 'https://api.oficialdata.com.br/v1/consultas/4711/documento',
        ];
    }

    /**
     * Bloco da tela → contrato v1. O motor grava em `resultado_dados` a projeção da TELA
     * (`status` em texto, datas `d/m/Y`, `arquivo_rpa`/`arquivo_path` com caminho do disco); a API
     * entrega o DTO, que é a verdade. Bloco ilegível (classe desconhecida) segue como veio, sem
     * inventar veredito.
     */
    public function projetarResposta(array $dados): array
    {
        $dto = CndtResultadoV1::deBloco($dados);

        if ($dto === null) {
            return $dados;
        }

        $v1 = $dto->paraArrayV1();
        unset($v1['arquivo_comprovante']);

        return $v1 + array_intersect_key($dados, array_flip(['validador_url', 'documento_url']));
    }

    public function notas(): array
    {
        return [
            [
                'titulo' => '"Positiva com Efeitos de Negativa" é REGULAR',
                'nivel' => 'critico',
                'paragrafos' => [
                    'São três desfechos, não dois. `POSITIVA_COM_EFEITO_NEGATIVA` significa que existe débito '
                        .'trabalhista, mas garantido por depósito/penhora ou com exigibilidade suspensa — a '
                        .'Justiça do Trabalho equipara essa situação à negativa.',
                    'Ler `classe != NEGATIVA` como "tem dívida trabalhista" reprova um alvo regular num '
                        .'parecer. O campo `regular` já resolve isso: só a `POSITIVA` pura é `false`.',
                ],
            ],
            [
                'titulo' => 'A resposta é 202: a emissão roda na fila',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'O `POST` responde `202` com `data[0].protocolo` na hora, e a certidão chega depois. '
                        .'Consulte `GET /v1/consultas/{protocolo}` a cada poucos segundos: ele NÃO cobra e não '
                        .'fala com o TST. Enquanto roda responde `202`; quando termina, `200` com a certidão '
                        .'(ou um `6xx` dizendo o que houve).',
                    'Medido no robô (não é SLA): cerca de 13 s do pedido aceito ao PDF arquivado — desafio '
                        .'anti-robô, leitura e emissão. A fila pode somar alguns segundos.',
                    'O `header.billable` já vem `true` no `202`: o valor foi debitado na aceitação. Não some o '
                        .'preço de novo quando o `200` chegar.',
                ],
            ],
            [
                'titulo' => 'Proteção automática contra pedido duplicado',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'Quem usa o sistema só pede a certidão. O código da integração cria e guarda um '
                        .'identificador técnico chamado `Idempotency-Key`. Ele é separado do token de acesso '
                        .'e não precisa ser digitado nem copiado por uma pessoa.',
                    'Use os exemplos de backend Node.js ou PHP/Laravel desta página. A função recebe o ID '
                        .'interno do pedido já existente no ERP e o token do servidor, e cuida da chave '
                        .'automaticamente. O ID interno também não deve conter CPF/CNPJ.',
                    'Se a conexão cair, execute a função de novo com o mesmo ID e os mesmos dados. Dentro '
                        .'de '.(int) config('api.idempotencia.janela_horas', 24).' horas, a API reconhece a '
                        .'repetição e devolve o mesmo protocolo, sem outra consulta ou cobrança. Os exemplos '
                        .'guardam o protocolo e passam a acompanhar por GET, que não cobra.',
                    'Outra emissão usa outro ID interno. Não apague o registro de um pedido para tentar '
                        .'novamente: perder a chave remove a proteção. Se o prazo acabar sem protocolo '
                        .'guardado, os exemplos param para conferir o histórico antes de repetir. Uma nova '
                        .'emissão usa a cota do plano ou o saldo, conforme as condições da conta.',
                    'Quando o TST falha ou o desafio anti-robô não é resolvido no teto de tentativas, a resposta '
                        .'é um `6xx` de falha transitória, o valor volta ao saldo e nada é dito sobre o alvo.',
                ],
            ],
        ];
    }

    private function manifesto(): ManifestoFonte
    {
        return (new CndtFonte)->manifesto();
    }
}
