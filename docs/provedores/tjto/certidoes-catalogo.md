---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [tjto, certidoes, catalogo]
---

# TJTO — modalidades de certidão

[Contrato](certidoes.md) · [Ledger](certidoes-smokes.md)

Disponibilidade de formulário não comprova entrega. Emissão negativa/PDF medidos antes de código.

| Tipo | 1º PF | 1º PJ | 2º PF | 2º PJ |
|---|---|---|---|---|
| Cível | PDF | PDF Brasil; manual INSS/casa | PDF | PDF Brasil/casa; manual INSS |
| Criminal | PDF | PDF Brasil; manual INSS/casa | PDF | PDF Brasil/casa/INSS |
| Falência/recuperação | PDF | boleto exigido; fechado | ausente | ausente |
| Execuções Fiscais | PDF | boleto exigido; fechado | ausente | ausente |
| Geral | PDF | PDF Brasil; manual INSS/casa | PDF | PDF Brasil; manual INSS/casa |
| Tutela/Curatela | PDF | PDF Brasil; manual INSS/casa | ausente | ausente |

Nove chaves automáticas; dezesseis capacidades PF/PJ com PDF. Não foi pago nenhum boleto.
Todos os encaminhamentos manuais falham com estorno; não criam protocolo nem determinam veredito.
Manual oferece PF as mesmas seis modalidades no 1º e três no 2º; PJ omite Tutela e inclui
Recuperação Extrajudicial no 1º. Essa modalidade manual adicional não foi publicada como automática.

Custo de execução observado: R$ 0; a Portaria/PDF ressalva custas PJ. O provider bloqueia
Falência/Execuções Fiscais PJ independentemente do gate. Preço ao cliente segue catálogo vigente,
acordos e assinatura Corporativo ao custo, sem alterar a escada fiscal. Gates independentes por
modalidade/grau/PF-PJ default false. Nenhum fallback pago. Manual permanece não homologado.
