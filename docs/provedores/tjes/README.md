---
status: em-andamento
atualizado: 2026-11-02
owner: OficialData
tags: [judicial, tribunal, tjes]
---

# TJES — memória de cobertura

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **ES**.

## Onde retomar

**02/11/2026 — a barreira do ES foi medida, e não é egresso.** `sistemas.tjes.jus.br` e
`www.tjes.jus.br` devolvem **403 (`server: awselb/2.0`, 118 bytes)** ao cliente HTTP, e o 403 se
repete **igual pela saída residencial** (9,0 s pelo IPRoyal, mesmo corpo). Isso separa o ES do
TJBA, onde o 403 era contra o datacenter e o residencial abria: aqui trocar de IP não resolve.

🔴 **Medido depois, no mesmo dia: o navegador honesto TAMBÉM leva 403.** `comChromeHonesto`
(Chrome 153 real, `spawn` + `connect`, zero stealth) abriu os dois endereços e recebeu **403 com
o título de página literal `403 Forbidden`**, em 2,7 s cada. Então não é só cliente HTTP: o ES
recusa datacenter por curl, residencial por curl **e** navegador real do datacenter.

Resta **uma** combinação não medida: navegador honesto **saindo pelo residencial**. É exatamente a
mesma pendência que ficou aberta no eproc do TJAL, e lá o acumulado apontava para 403. Até medir,
o ES é o perfil "lista de rede", não "rota".

⚠️ **Tentado em 03/11 e NÃO medido, por defeito da ferramenta, não do tribunal.** A imagem do
`rpa-1` não traz `src/proxy-local.js`, e a ponte local escrita à mão para o teste quebrou o túnel
TLS: deu `ERR_SSL_PROTOCOL_ERROR` em tudo, inclusive num alvo de controle neutro (`api.ipify.org`).
Como o controle também falhou, **nada se conclui sobre o ES nesta tentativa**. Refazer com a ponte
do repositório embarcada na imagem, ou com a ponte corrigida.

Também registrado lá: o ES **só emite a negativa** (candidato a nível B), recusa por **homonímia**
e não por existir processo, e declara que a certidão de PJ traz *"resultado da busca (positivo ou
negativo), data de distribuição, classe da ação, cartório distribuidor"* — indício de que entrega
o positivo com detalhe. Nada disso está provado por emissão.

A InfoSimples **não tem nenhum slug de ES**: o caminho é robô próprio ou nada.

## Documentos neste diretório

- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- Contratos e provas por sistema nos links abaixo; pendência não significa integração entregue.

## Contratos, provas e contexto

- Contrato específico ainda precisa ser consolidado; não criar parâmetros ou prometer cobertura com base apenas no nome do tribunal.
- [Inventário documental completo](../tribunais/referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-11-03 — Tentativa pelo residencial com Chrome honesto FALHOU por defeito da ponte local escrita à mão (`ERR_SSL_PROTOCOL_ERROR` inclusive no alvo de controle). Nada se conclui; a 4ª combinação segue não medida.
- 2026-11-02 — 403 em TRÊS transportes: curl do datacenter, curl do residencial e **Chrome honesto do datacenter** (título `403 Forbidden`). Falta só navegador honesto pelo residencial. Custo R$ 0,00.
- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
