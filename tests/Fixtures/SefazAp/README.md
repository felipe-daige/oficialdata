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
