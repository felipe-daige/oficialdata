<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * Certidão CRIMINAL do **MPSP** — Notícias de Fato e Procedimentos Investigatórios Criminais.
 *
 * Irmã da {@see CertidaoMpspCivelFonte}: mesma origem, mesmo fluxo, mesmo robô. Muda só o
 * `tipo_certidao` na etapa 1 — e por isso é uma fonte comercial separada, como o par cível/criminal
 * do TRF6 e do TJMG: é outra emissão e outro documento.
 *
 * 🔴 **Esteve fora do ar e VOLTOU.** Em 2026-09-09 pela manhã a origem devolvia `Erro 400` no
 * endpoint do relatório — medido 3 vezes, em PF e PJ, enquanto o cível atendia normalmente pelo
 * MESMO endpoint. Era instabilidade do servidor deles, não limite de cadência nem defeito da
 * automação: à tarde voltou sozinha. Por isso a falha do provider é `retry`, não `fatal`.
 *
 * ✅ **Natureza conferida abrindo o PDF**, que é o passo que não se pula: o documento traz o
 * cabeçalho `CAOCRIM — CENTRO DE APOIO OPERACIONAL DAS PROMOTORIAS DE JUSTIÇAS CRIMINAIS` (o cível
 * traz `CAO CÍVEL E TUTELA COLETIVA`). ⚠️ O corpo da certidão é IDÊNTICO nas duas — mesma frase de
 * "NADA CONSTA", sem a palavra "criminal" em lugar nenhum além do cabeçalho. Conferir pelo texto do
 * veredito não distingue as duas; foi assim que o TJMG entregou cível por criminal em 2026-08-28.
 *
 * ⚠️ **PF exige mais dados.** O formulário declara: nome + CPF **ou** nome + data de nascimento +
 * nome da mãe. O robô manda o que vier e a origem decide — mas o alvo PF sem nascimento e sem
 * filiação pode ser recusado no balcão.
 */
class CertidaoMpspCriminalFonte extends CertidaoMpspCivelFonte
{
    public function chave(): string
    {
        return 'certidao_mpsp_criminal';
    }

    public function slug(): string
    {
        return 'mpsp/certidao-criminal';
    }

    public function fornece(): array
    {
        return ['certidao_mpsp_criminal'];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.certidao_mpsp_criminal', 1.00);
    }

    public function params(array $alvo): array
    {
        // 🔴 `tipo_certidao` à ESQUERDA do `+`: o operador preserva a chave da esquerda e descarta
        // a da direita em silêncio ([[feedback-array-mais-nao-sobrescreve]]). Invertido, o `Civil`
        // da mãe venceria e o card criminal emitiria a certidão cível — sem erro nenhum aparecer.
        return ['tipo_certidao' => 'Criminal'] + parent::params($alvo);
    }
}
