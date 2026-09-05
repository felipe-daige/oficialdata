<?php

namespace App\Services\Api;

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
 * latência e o exemplo têm uma fonte só. Card em prospecção (`integravel()` = false, herdado):
 * publica o card, não liga o endpoint nem a cobrança.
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
                'nome' => 'documento',
                'tipo' => 'string',
                'obrigatorio' => true,
                'descricao' => 'CPF (11 dígitos) ou CNPJ (14 dígitos) do interessado. Com ou sem máscara.',
                'exemplo' => '19131243000197',
            ],
            [
                'nome' => 'tipo_pessoa',
                'tipo' => 'string',
                'obrigatorio' => false,
                'descricao' => '`PF` ou `PJ`. Omitido, é deduzido pelo tamanho do documento.',
                'exemplo' => 'PJ',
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
            ['caminho' => 'arquivo_comprovante', 'tipo' => 'string', 'descricao' => 'Caminho interno do PDF arquivado; o download sai por rota nossa, não pela URL da origem.', 'nulo' => true],
        ];
    }

    public function exemploRequisicao(): array
    {
        return ['documento' => '19131243000197'];
    }

    public function exemploResposta(): array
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
            'arquivo_comprovante' => 'rpa/cndt/cndt__certidao__2026-09-01T22-57-47-756Z.pdf',
        ];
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
                'titulo' => 'Reemitir é grátis, e a fonte é retry-bounded (não idempotente por chave)',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'A CNDT é gratuita e pública na origem; cada emissão gera uma certidão nova, com número '
                        .'próprio. Não há `Idempotency-Key` obrigatória — repetir não protocola um ato pago, '
                        .'só consome mais uma resolução de captcha do nosso lado.',
                    'O provider tem teto de tentativas de captcha. Estourou o teto, a chamada volta como '
                        .'falha transitória, sem cobrança e sem virar veredito sobre o alvo.',
                ],
            ],
            [
                'titulo' => 'Síncrona, ~13 s',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'A origem gera o PDF na hora — não há protocolo nem segunda etapa. Medido em smoke: '
                        .'~13 s da chamada aceita ao documento arquivado (desafio + OCR + emissão + download).',
                ],
            ],
        ];
    }

    private function manifesto(): ManifestoFonte
    {
        return (new CndtFonte)->manifesto();
    }
}
