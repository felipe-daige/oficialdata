<?php

namespace App\Services\Consultas\Contracts;

/**
 * Fonte processual que DESCOBRE processo mas não entrega a trilha de movimentações.
 *
 * É o caso da consulta pública do Projudi do TJPR: devolve a relação (número, classe, partes) e a
 * ficha com os atos não é completada. Serve à busca por CPF/CNPJ e à vigilância da parte — que
 * prometem achar processo —, e NÃO ao monitoramento, que promete avisar de movimentação. Medido
 * em 2026-10-01: 32 processos TJPR no acervo, zero movimentações.
 *
 * 🔴 Contrato, não lista: quem decide é o `TribunalRouter`, e fonte nova da mesma natureza nasce
 * fora do monitoramento só por declarar isto. Quem completar a ficha remove a interface.
 */
interface FonteSemMovimentacoes {}
