<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * Certidão CRIMINAL da Justiça Federal unificada (CJF) — `tipo=2`.
 *
 * Par comercial da `certidao_trf`: mesma origem, mesmo slug, mesma entrega assíncrona por e-mail —
 * muda só o `tipo`, que é escalar e por isso cobra outra chamada. Toda a máquina (correlação por
 * endereço único, leitura de `detalhes_certidao.tribunais`, estado EM_ANDAMENTO) vem de
 * {@see CertidaoTrfFonteBase} sem uma linha própria.
 *
 * ⚠️ **Mesma cobertura da cível, e a mesma ausência: MG fica de fora.** `coberturaPorRegiao()` é
 * herdada e continua declarando o TRF6 como região não coberta — para o criminal federal de Minas
 * o caminho é a `certidao_trf6_criminal`, que é outra origem.
 *
 * ✅ **PROVADA em smoke pago 2026-09-08** (`33000167000101`, R$ 0,24, `200`): o PDF veio
 * *"CERTIDÃO JUDICIAL **CRIMINAL** NEGATIVA Nº 4255129/2026 — PROCESSOS de classes CRIMINAIS
 * contra: NÃO CONSTAM"*, com folha do TRF1 e do TRF5. Abrir o PDF é o passo que não se pula: a
 * resposta NÃO traz campo de natureza, e foi assim que o TJMG entregou cível no lugar de criminal.
 * Sai SÍNCRONA (ao contrário do que o nome "entrega por e-mail" sugere — o assíncrono é um estado
 * possível do CJF, não a regra). Por isso não nasce gateada: a irmã cível também não é, e o gate
 * existia só até esta medição.
 *
 * ⚠️ **Vale para PF e PJ.** Certidão criminal de pessoa jurídica não é redundância: responsabiliza
 * a empresa por crime ambiental e pela Lei Anticorrupção, e é item nominal das listas de
 * antecessores em due diligence imobiliária — foi o pedido que motivou esta classe.
 */
class CertidaoTrfCriminalFonte extends CertidaoTrfFonteBase
{
    public function chave(): string
    {
        return 'certidao_trf_criminal';
    }

    protected function tipo(): string
    {
        return '2';
    }
}
