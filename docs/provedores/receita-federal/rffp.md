---
status: concluido
atualizado: 2026-12-22
owner: OficialData
tags: [provedor, receita-federal, rffp, integridade, penal]
---

# Representações Fiscais para Fins Penais (RFFP)

[Visão geral](README.md) · [Smokes](smokes.md)

A Receita publica quem ela representou ao Ministério Público Federal por crime contra a ordem
tributária, contra a Previdência, contrabando ou descaminho. A lista cobre representações enviadas
desde 14/11/2018. Serve à investigação: se a Receita já mandou o caso ao MPF, ele aparece aqui antes
de virar processo penal.

- **Chave:** `rfb_representacao_penal` (`RffpRepresentacaoPenalFonte`), grupo Integridade e sanções,
  pergunta "Processos administrativos e especiais".
- **Provider:** `rfb_rffp` (`RfbRffpProvider`), gratuito, sem captcha e sem login.
- **Leitor do PDF:** `App\Services\Consultas\Rffp\RelatorioRffp` sobre o `pdftotext -layout`.

## Contrato

Duas chamadas na mesma sessão, em `https://servicos.receitafederal.gov.br/servico/rffp`:

1. `GET /` (a página). Entrega o cookie do balanceador (`TS...`). Sem ele a consulta fica 60 s sem
   resposta e devolve `504`.
2. `GET /rffp?cpf=<11 dígitos>` ou `GET /rffp?cnpj=<8 dígitos>`. A tela aceita o CNPJ inteiro ou a
   raiz e pesquisa pela raiz por padrão; a fonte usa a raiz, que cobre matriz e filiais. A tela também
   pesquisa por nome (`nome=` com o valor codificado duas vezes, `nomeCompleto=true|false`), que a
   fonte não usa: nome amplo leva `504` depois de uns 70 s.

| Resposta | Significado | Desfecho |
|---|---|---|
| `text/plain` `nenhum_registro_encontrado` | nada consta | `nao_encontrado`, Negativa, comprovante nosso |
| `application/pdf` | relatório com as representações | `sucesso`, Positiva, o PDF vira o comprovante |
| `text/html` | a tela trata como "tempo excedido" | `retry`, sem cobrar |
| `5xx`, sem resposta | falha de transporte | `retry`, sem cobrar |

O PDF repete um bloco por representação: contribuinte e documento, número do processo, área
(Fiscalização, Tributação), unidade da Receita, encaminhamento e data, responsáveis (nome, cargo e
CPF mascarado `xxx.109.897-xx`) e a tipificação (artigo em caixa alta, descrição em caixa mista). As
colunas se separam por dois ou mais espaços e a largura muda de página para página: o leitor nunca
lê por posição. O cabeçalho traz `PESQUISA POR CNPJ RAIZ: 33.000.167/xxxx-xx` e o período; o
provider recusa (`retry`) relatório cujos dígitos visíveis não batem com o documento pedido.

PDF que não se deixa ler não vira nada consta: a Receita só gera o PDF quando há representação, e
ele sai como um registro que manda ler o documento anexo.

A pesquisa por CPF acha o CONTRIBUINTE representado, não quem aparece como responsável da empresa.

## Log

- 22/12/2026 — Fonte no ar, aberta ao público. Prova R$ 0 antes do gate: CNPJ da casa, nada consta;
  raiz da Petrobras, 7 representações lidas (1 a 47 responsáveis por processo) e PDF de 49 KB; CPF de
  teste, nada consta (o positivo de PF ainda não foi visto, e o layout do PDF é o mesmo por contribuinte).
  [Smokes](smokes.md).
