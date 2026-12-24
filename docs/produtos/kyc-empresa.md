---
status: em-andamento
atualizado: 2026-12-23
owner: Felipe
tags: [produtos, kyc, cnpj]
---

# KYC de empresa

Uma consulta por CNPJ que junta cadastro, dívida ativa da União, cobranças (bureau Quod), débitos
trabalhistas (CNDT) e processos (38 tribunais pelo CNJ), com veredito. Contrato, fontes, preço e
prazo: [KYC de empresa: API](../plataforma/api/kyc-empresa.md).

**Só admin até o smoke pago**, na API e na tela.

| Onde | Caminho |
|---|---|
| Tela | `/app/consultas/kyc-empresa` (`ConsultaKycEmpresaController`) |
| API | `POST /v1/consultas/kyc-empresa` e `POST /v1/orcamento/kyc-empresa` |
| Composição, preço e matriz | `app/Support/Kyc/` |
| Veredito e blocos | `App\Services\Api\Kyc\ResultadoKycEmpresa` |

## Falta

- [x] API, tela, prazo por CNPJ com devolução ao saldo
- [ ] Smoke pago (só com OK do Felipe) e abertura
- [ ] Fila própria, a decidir antes de abrir
- [ ] Módulos sócios e protestos; trabalhista completo (CEAT)

## Log de progresso

- 23/12/2026: API e tela construídas, só admin. Nenhum smoke de ponta a ponta.
