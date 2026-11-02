---
status: em-andamento
atualizado: 2026-11-02
owner: OficialData
tags: [provedor, evidencias, tjam]
---

# TJAM — provas e smokes

[Visão geral](README.md) · [Catálogo](catalogo-operacional.md)

## 2026-10-07 — organização, sem nova consulta

Foi verificada a presença das classes, providers e entradas comerciais. Não foi executada
consulta externa, emissão, protocolo ou débito. Essa verificação não é smoke do serviço.

As provas existentes permanecem nos contratos específicos deste diretório ou no ledger do
intermediário. Não há smoke positivo novo nesta reorganização; ausência de ledger próprio
não autoriza afirmar que o serviço nunca foi testado.

## Novas medições

Acrescentar, sem reescrever entradas anteriores: data, operação e escopo, referência de evidência
privada, resultado, custo de origem/solver e limitações. Nunca salvar segredo ou sessão aqui.

## 2026-11-02 — CPF continua sem prova no e-SAJ

Três corridas, **todas vazias**: 1º grau com dois CPFs distintos de partes publicadas no DJEN
(Juizado Especial de comarca do interior e Manaus) e 2º grau com um deles. As partes têm processo
ativo no tribunal, então o vazio levanta a suspeita de que esses acervos não respondem pelo índice
do e-SAJ consultado — a mesma dúvida levantada no TJCE no mesmo dia. **Nada foi liberado**; medir o
acervo antes de tentar de novo.

Alvo colhido no DJEN do CNJ (parte de processo cível, com o número CNJ para conferência), CPF
resolvido pela nossa `busca_cpf_por_nome`. Nome e CPF em `assets-privados/varredura-pf-20261102/`;
aqui só o CNJ. Sem emissão, protocolo ou débito de cliente. Autorização do Felipe em 02/11/2026.

## 2026-11-02 — a base do e-SAJ responde só pela origem 0001 (medição)

Veio do vazio em PF, mas o achado é de COBERTURA e vale para CNPJ, que é o que se vende hoje.

Leitura por NÚMERO, R$ 0, de processos publicados no DJEN do próprio tribunal:

| número | origem | desfecho no e-SAJ |
|---|---|---|
| 0416575-90.2024.8.04.0001 | 0001 | **ficha completa** (3ª Vara do Juizado Especial Cível, Fórum de Manaus) |
| 0619490-46.2015.8.04.0001 | 0001 | **reconhecido**, em segredo de justiça — portal pede senha, logo está na base |
| 0179906-61.2026.8.04.1000 | 1000 | não localizado |
| 0337434-61.2026.8.04.1000 | 1000 | não localizado |
| 0163773-75.2025.8.04.1000 | 1000 | não localizado |
| 0009128-66.2026.8.04.6300 | 6300 | não localizado |
| 0601184-73.2022.8.04.6600 | 6600 | não localizado |

Origem 0001: 2 de 2 reconhecidos. Origem 1000 e interior: 0 de 5. Em amostra de **300 publicações
recentes do TJAM** no DJEN, a origem 0001 é **9,3%** (1000 sozinha é 58%).

🔴 **Consequência comercial:** `tjam_esaj_primeiro_grau` e `_segundo_grau` são vendidos como
"Processos do 1º/2º grau (Amazonas)" e enxergam uma fatia do tribunal. Não existe fonte PJe do TJAM,
então o restante não é alcançável por caminho nenhum — nem descoberta, nem leitura por número. A
restrição foi declarada no `limite` do kit e no card (`catalogo_fontes`, nota âmbar "Base parcial do
tribunal"). **Nada foi pausado**: a decisão de manter, repreçar ou pausar é do Felipe.

Pendência aberta: fonte PJe do TJAM (descoberta por documento + leitura por número).
Sem consulta paga, emissão ou alteração de gate nesta medição.
