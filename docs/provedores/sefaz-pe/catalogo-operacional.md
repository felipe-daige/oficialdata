---
status: em-andamento
atualizado: 2026-11-01
owner: OficialData
tags: [provedor, catalogo, sefaz-pe]
---

# SEFAZ-PE — catálogo operacional

[Contrato e estado](README.md) · [Ledger](smokes.md)

| Chave vendida | Executor atual | Caminho próprio |
|---|---|---|
| `cnd_estadual`, `uf=PE` | `infosimples`, `sefaz/pe/certidao-debitos` | Em descoberta e-Fisco/SSO, sem provider/fonte/gate PE |

Chave, preço, cota e card permanecem nas autoridades existentes. Não substituir negativa/narrativa
por regularidade fiscal por semelhança de nome. Sem fallback pago após troca de executor;
abertura das novas UFs conjunta. Nenhum custo próprio de emissão foi homologado.

Em01/11,17:43, cadastro concluído pelo operador liberou menu e formulário **Certidão Negativa**
no Portal de Atendimento, com CNPJ/CPF/IE e Pesquisar. Controller medido: Pesquisar chama
FaaS`certidaoNegativa` e espera PDF/base64; smoke próprio preparado sem executar, aguardando
autorização específica. Sem alvo/clique real; transporte HTTP, escopo e documento em descoberta.
Erros legados preservados, diagnóstico de iframes
corrigido/testado; acesso ao formulário não homologa GPF ou emissão. Sem provider PE, abertura
de gate ou chamada de descoberta ao intermediário.
