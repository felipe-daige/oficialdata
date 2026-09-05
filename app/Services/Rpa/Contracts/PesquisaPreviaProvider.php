<?php

namespace App\Services\Rpa\Contracts;

use App\Services\Rpa\Dto\PesquisaPreviaConsulta;
use App\Services\Rpa\Dto\PesquisaPreviaResultado;

/**
 * A porta pela qual a Pesquisa Prévia entra no sistema — e o motivo de a camada RPA existir sem
 * contaminar nada acima dela.
 *
 * Duas implementações estão previstas e NENHUMA delas existe ainda (a F1 é fundação):
 *
 *   F2 · `RpaPesquisaPreviaAdapter`         — dirige o portal, raspa o HTML
 *   F7 · `WebServicePesquisaPreviaAdapter`  — chama `ConsultaPesquisaPrevia_v4` quando o convênio sair
 *
 * 🔴 **Parser de HTML não atravessa esta interface.** O que sai daqui é `PesquisaPreviaResultado`,
 * com os campos do contrato oficial. No dia da troca, muda o adapter e nada acima percebe — que é a
 * diferença entre uma migração de uma linha e uma reescrita.
 */
interface PesquisaPreviaProvider
{
    /**
     * 🔴 Uma chamada = uma UF = **uma cobrança**. Emolumento debitado do nosso saldo pré-pago,
     * idêntico nos dois caminhos: o RPA não economiza um centavo, evita a negociação.
     */
    public function pesquisaPrevia(PesquisaPreviaConsulta $consulta): PesquisaPreviaResultado;

    /** `rpa` ou `webservice` — vai gravado no resultado, para a auditoria saber quem produziu o quê. */
    public function origem(): string;

    /** A porta está utilizável agora? Sem isto o chamador descobre a sessão morta protocolando. */
    public function disponivel(): bool;
}
