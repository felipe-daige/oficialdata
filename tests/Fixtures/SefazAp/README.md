# Fixtures AP

- `negativa-original.pdf`: bytes originais da segunda emissão especificamente autorizada em
  31/10/2026,18:54:38BRT, CNPJ próprio OficialData/F D D. Nenhuma credencial/cookie/token.
  SHA256`42059036f70f7693041831bf4fbb148b8910e6a68647e680b6ab51bb3a30683a`.
- `negativa-original.txt`: texto extraído do mesmo arquivo por `pdftotext -layout` no RPA.
- `negativa-transcrita.txt`: transcrição visual do **primeiro** ato, cujo PDF não foi arquivado;
  o controle difere do segundo ato. Não é extração dos bytes PDF.
- PDF sintético nos testes: somente transporte/erros; não representa homologação externa.

Contrato e ledger: `docs/provedores/sefaz-ap/`. Originais e contexto privado em
`assets-privados/cnd-estadual-descoberta-20261031/`. Não refazer emissão ao atualizar fixtures.

- `negativa-brasil-salomao.pdf` e `.txt`: original do terceiro expressamente autorizado em
  02/11/2026,13:26:04, CNPJ44.230.464/0001-60; controleEF2E.FA5E.9D15.0F61,
  SHA256`8bc2395392ff95e3b9e8031a49d88372e1ff995ca781f9a376df1cd34a492bab`.
  PDF não traz razão social; teste exige CNPJ correto e recusa bytes para o outro alvo.
