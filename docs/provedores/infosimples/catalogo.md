---
status: concluido
atualizado: 2026-07-29
owner: Felipe
tags: [provedor, infosimples, catalogo, slugs]
---

# InfoSimples — catálogo bruto de endpoints

> **Origem:** listagem completa da documentação do painel autenticado, colada pelo Felipe em
> **2026-07-29**. Substitui o dump anterior da página pública (v2.2.37, 860 slugs), que estava
> desatualizado: **59 endpoints saíram** do catálogo e **9 entraram**.
>
> **Para que serve:** *localizar* um slug e saber se ele exige habilitação. **Nunca inferir
> parâmetro daqui** — parâmetro vem do contrato em
> [`README.md`](README.md), a doc canônica da integração, que é a
> autoridade. Este arquivo é nível 4.

## Legenda

| Marca | Significado |
|---|---|
| 🔒 | **Restrito** — exige habilitação prévia da conta. Chamar sem isso devolve **`603`** (não billable), com o link do formulário na resposta |
| — | Aberto ao token padrão |

**Restrito ≠ pausado ≠ indisponível.** Restrição é permissão de conta e dura até aprovarem o
formulário. Pausa e indisponibilidade são estado da origem e mudam sozinhas — o estado
operacional do momento fica no snapshot em [`README.md`](README.md) §6.

## Números

| | Slugs |
|---|---:|
| **Total no catálogo** | **810** |
| Abertos | 607 |
| 🔒 Restritos | **203** (25 %) |
| Famílias | 86 |

## Endpoints por família

Ordenado por tamanho da família.

### SEFAZ — `sefaz/` · 137 slug(s) · 🔒 26 restrito(s)

- `sefaz/ac/certidao-debitos`
- `sefaz/ac/nfce`
- `sefaz/al/certidao-debitos`
- `sefaz/al/dec/caixa-postal`
- 🔒 `sefaz/al/ipva`
- `sefaz/al/nfce`
- 🔒 `sefaz/am/cadastro-veiculo`
- `sefaz/am/certidao-debitos`
- `sefaz/am/certidao-debitos-cert`
- 🔒 `sefaz/am/ipva`
- `sefaz/am/nfce`
- `sefaz/am/nfce-completa`
- `sefaz/ap/certidao-debitos`
- `sefaz/ap/nfce`
- `sefaz/ba/certidao-debitos`
- 🔒 `sefaz/ba/guia-ipva`
- 🔒 `sefaz/ba/ipva`
- 🔒 `sefaz/ba/ipva-notificado`
- `sefaz/ba/nfce`
- `sefaz/ba/nfce-completa`
- `sefaz/cadastro-centralizado`
- `sefaz/ce/cert-regulariedade`
- `sefaz/ce/certidao-debitos`
- `sefaz/ce/cfe`
- `sefaz/ce/dec/caixa-postal`
- `sefaz/ce/emissao-dae`
- 🔒 `sefaz/ce/ipva`
- `sefaz/ce/nfce`
- `sefaz/ce/nfe`
- `sefaz/certidao-debitos`
- `sefaz/df/certidao-debitos`
- `sefaz/df/certidao-divida-ativa`
- 🔒 `sefaz/df/iptu`
- 🔒 `sefaz/df/ipva`
- `sefaz/df/iss`
- `sefaz/df/nfce`
- `sefaz/es/certidao-debitos`
- `sefaz/es/dec/caixa-postal`
- `sefaz/es/nfce`
- `sefaz/go/certidao-debitos`
- `sefaz/go/dec/caixa-postal`
- 🔒 `sefaz/go/ipva`
- `sefaz/go/nfce`
- `sefaz/go/nfce-completa`
- `sefaz/go/produtor-rural`
- `sefaz/ma/certidao-debitos`
- `sefaz/ma/certidao-divida-ativa`
- `sefaz/ma/dec/caixa-postal`
- `sefaz/ma/nfce`
- `sefaz/mg/cadin`
- `sefaz/mg/certidao-debitos`
- 🔒 `sefaz/mg/debitos-ipva`
- `sefaz/mg/dec/caixa-postal`
- `sefaz/mg/nfce-resumida`
- 🔒 `sefaz/mg/parcelamento`
- `sefaz/mg/protesto`
- 🔒 `sefaz/mg/simulacao-ipva`
- `sefaz/ms/certidao-debitos`
- `sefaz/ms/dec/caixa-postal`
- 🔒 `sefaz/ms/ipva`
- `sefaz/ms/nfce`
- `sefaz/mt/certidao-debitos`
- `sefaz/mt/credenciamentos`
- `sefaz/mt/dec/caixa-postal`
- 🔒 `sefaz/mt/extrato-ipva`
- 🔒 `sefaz/mt/ipva`
- `sefaz/mt/nfce`
- `sefaz/mt/primeiro-emplacamento`
- `sefaz/mt/reimpressao-cnd`
- `sefaz/nfce`
- `sefaz/pa/certidao-debitos`
- `sefaz/pa/dec/caixa-postal`
- `sefaz/pa/ipva`
- `sefaz/pa/nfce`
- `sefaz/pb/certidao-debitos`
- `sefaz/pb/emissao-dar`
- 🔒 `sefaz/pb/ipva`
- `sefaz/pb/nfce`
- `sefaz/pe/certidao-debitos`
- `sefaz/pe/crf`
- `sefaz/pe/crf-movel`
- `sefaz/pe/dec/caixa-postal`
- `sefaz/pe/divida-ativa`
- `sefaz/pe/nfce`
- `sefaz/pi/certidao-debitos`
- `sefaz/pi/cnda`
- 🔒 `sefaz/pi/ipva`
- `sefaz/pi/nfce`
- `sefaz/pi/visualizar-cert`
- `sefaz/pr`
- `sefaz/pr/cadin`
- `sefaz/pr/certidao-debitos`
- `sefaz/pr/dec/caixa-postal`
- 🔒 `sefaz/pr/divida-ativa`
- 🔒 `sefaz/pr/guia-ipva`
- 🔒 `sefaz/pr/ipva`
- `sefaz/pr/nfce`
- `sefaz/rj/certidao-debitos`
- `sefaz/rj/certidao-debitos-cert`
- `sefaz/rj/dec/caixa-postal`
- 🔒 `sefaz/rj/ipva/darj`
- `sefaz/rj/nfce-completa`
- `sefaz/rj/nfce-resumida`
- `sefaz/rn/certidao-debitos`
- `sefaz/rn/nfce-resumida`
- `sefaz/ro/certidao-debitos`
- `sefaz/ro/dec/caixa-postal`
- 🔒 `sefaz/ro/ipva`
- `sefaz/ro/nfce-completa`
- `sefaz/ro/nfce-resumida`
- `sefaz/rr/certidao-debitos`
- `sefaz/rr/nfce`
- `sefaz/rs/cadin-cfil`
- `sefaz/rs/certidao-debitos`
- 🔒 `sefaz/rs/debitos`
- `sefaz/rs/nfce-resumida`
- `sefaz/rs/nfce-svrs`
- `sefaz/sc/certidao-debitos`
- `sefaz/sc/dec/caixa-postal`
- `sefaz/sc/divida-ativa`
- `sefaz/sc/nfce`
- `sefaz/sc/nfe`
- `sefaz/se/certidao-debitos`
- `sefaz/se/nfce`
- `sefaz/sp/cadin`
- `sefaz/sp/certidao-debitos`
- `sefaz/sp/cfe`
- `sefaz/sp/cfe-completa`
- 🔒 `sefaz/sp/debitos-veiculo`
- `sefaz/sp/dec/caixa-postal`
- `sefaz/sp/nfce`
- `sefaz/sp/nfe`
- `sefaz/spu/certidao-imoveis`
- `sefaz/spu/dados-imoveis`
- `sefaz/to/certidao-debitos`
- 🔒 `sefaz/to/ipva`
- `sefaz/to/nfce`

### Prefeituras — `pref/` · 130 slug(s) · 🔒 19 restrito(s)

- `pref/ap/macapa/cnd`
- `pref/ap/santana/cnd`
- `pref/ba/camacari/cnd`
- `pref/ba/ilheus/cnd`
- `pref/ba/juazeiro/cnd`
- `pref/ba/salvador/cnd`
- `pref/ba/salvador/nada-consta`
- `pref/ba/salvador/nfs`
- `pref/ce/caucaia/cnd`
- `pref/ce/fortaleza/cnd`
- `pref/ce/fortaleza/cpom`
- `pref/ce/jaguaretama/cnd`
- `pref/cpom`
- `pref/go/anapolis/cnd`
- `pref/go/aparecida-goiania/cnd`
- `pref/go/campos-verdes/cnd`
- `pref/go/catalao/cnd`
- `pref/go/firminopolis/cnd`
- `pref/go/goiania/cnd`
- `pref/go/itumbiara/cnd`
- `pref/go/jatai/cnd`
- `pref/go/morrinhos/cnd`
- `pref/go/perolandia/licitacoes`
- `pref/go/rio-verde/cnd`
- `pref/go/uruacu/cnd`
- `pref/ma/balsas/cnd`
- `pref/ma/sao-luis/cnd`
- `pref/mg/araujos/cnd`
- `pref/mg/belo-horizonte/cnd`
- 🔒 `pref/mg/belo-horizonte/cndiptu`
- 🔒 `pref/mg/belo-horizonte/iptu`
- `pref/mg/betim/cnd`
- `pref/mg/contagem/cnd`
- `pref/mg/contagem/nfs`
- `pref/mg/divinopolis/cnd`
- `pref/mg/itaguara/cne`
- `pref/mg/itauna/cnd`
- `pref/mg/janauba/cnd`
- `pref/mg/juatuba/cnd`
- `pref/mg/luz/cnd`
- `pref/mg/montes-claros/cnd`
- `pref/mg/nova-serrana/cnd`
- `pref/mg/para-minas/cnd`
- `pref/mg/santa-vitoria/cnd`
- `pref/mg/uberaba/cnd`
- `pref/mg/uberlandia/cnd`
- `pref/ms/calculadora-frete`
- `pref/ms/campo-grande/nfs`
- `pref/ms/chapadao-do-sul/cnd`
- `pref/ms/mundo-novo/cnd`
- `pref/ms/navirai/cnd`
- `pref/mt/cuiaba/cnd`
- `pref/mt/cuiaba/nfs`
- `pref/mt/rondonopolis/cnd`
- 🔒 `pref/pa/belem/multas`
- 🔒 `pref/pb/campina-grande/multas`
- 🔒 `pref/pb/joao-pessoa/multas`
- `pref/pb/mataraca/cnd`
- 🔒 `pref/pe/petrolina/multas`
- `pref/pe/recife/cnd`
- `pref/pe/recife/cpom`
- `pref/pe/recife/nfs`
- `pref/pr/curitiba/cnd`
- `pref/pr/francisco-beltrao/cnd`
- `pref/pr/maringa/cnd`
- `pref/rj/duque-de-caxias/cnd`
- 🔒 `pref/rj/rio-janeiro/cert-cad`
- 🔒 `pref/rj/rio-janeiro/cert-trib`
- `pref/rj/rio-janeiro/cnd`
- 🔒 `pref/rj/rio-janeiro/iptu`
- 🔒 `pref/rj/rio-janeiro/multas`
- `pref/rj/rio-janeiro/nfs`
- `pref/rn/natal/cnd`
- `pref/rn/touros/cnd`
- `pref/rs/canela/cnd`
- `pref/rs/caxias-do-sul/cnd`
- `pref/rs/farroupilha/nfs`
- `pref/rs/montenegro/cnd`
- `pref/rs/porto-alegre/cnd`
- `pref/rs/porto-alegre/issqn`
- `pref/rs/santa-cruz-do-sul/cnd`
- `pref/rs/tres-coroas/cnd`
- `pref/sc/balneario/cnd`
- `pref/sc/blumenau/cnd`
- `pref/sc/florianopolis/cnd`
- `pref/sc/itajai/cnd`
- `pref/sc/joinville/cnd`
- `pref/se/laranjeiras/cnd`
- `pref/sp/aracariguama/nfs`
- `pref/sp/campinas/cnd`
- `pref/sp/campinas/cpom`
- 🔒 `pref/sp/campinas/iptu`
- `pref/sp/guarulhos/cnd`
- `pref/sp/guarulhos/cndm`
- `pref/sp/hortolandia/cnd`
- 🔒 `pref/sp/jundiai/cert-trib-iptu`
- `pref/sp/mairipora/cnd`
- `pref/sp/mogi-cruzes/cnd`
- `pref/sp/mogi-cruzes/cpom`
- `pref/sp/osasco/cert-imov`
- `pref/sp/osasco/cert-nao-insc`
- `pref/sp/osasco/cert-trib`
- 🔒 `pref/sp/osasco/iptu`
- `pref/sp/ribeirao-preto/cnd`
- `pref/sp/sao-bernardo/cnd`
- `pref/sp/sao-carlos/cnd`
- `pref/sp/sao-paulo/ait`
- `pref/sp/sao-paulo/ait-listagem`
- `pref/sp/sao-paulo/cadin`
- `pref/sp/sao-paulo/caixa-postal`
- `pref/sp/sao-paulo/ccm`
- `pref/sp/sao-paulo/cpom`
- `pref/sp/sao-paulo/ctm`
- `pref/sp/sao-paulo/dados-imovel`
- 🔒 `pref/sp/sao-paulo/debitos-iptu`
- `pref/sp/sao-paulo/divida-ativa`
- `pref/sp/sao-paulo/dsv-digital`
- 🔒 `pref/sp/sao-paulo/ep`
- 🔒 `pref/sp/sao-paulo/iptu`
- 🔒 `pref/sp/sao-paulo/iptu2via`
- 🔒 `pref/sp/sao-paulo/multas`
- 🔒 `pref/sp/sao-paulo/multas-guias`
- `pref/sp/sao-paulo/nfs`
- `pref/sp/sao-paulo/ottc`
- `pref/sp/sao-paulo/recursos`
- `pref/sp/sao-paulo/tx-elevador`
- `pref/sp/sao-paulo/valor-ref`
- `pref/sp/sorocaba/cnd`
- `pref/sp/sumare/nfs`
- `pref/to/palmas/cnd`

### Tribunais — `tribunal/` · 103 slug(s) · 🔒 5 restrito(s)

- `tribunal/stj/certidao-negativa`
- `tribunal/tjba/primeiro-grau`
- `tribunal/tjdf/nada-consta`
- `tribunal/tjgo/nada-consta`
- `tribunal/tjma/nada-consta`
- `tribunal/tjmg/processo`
- `tribunal/tjms/obter-certidao`
- `tribunal/tjms/pedido-cert`
- `tribunal/tjmt/primeiro-grau-pf`
- `tribunal/tjpa/cert-criminal`
- `tribunal/tjpr/processo`
- `tribunal/tjrj/obter-certidao`
- `tribunal/tjrj/pedido-cert`
- `tribunal/tjrj/processo`
- `tribunal/tjrj/processo-eproc`
- `tribunal/tjrs/primeiro-grau`
- `tribunal/tjsc/obter-certidao`
- `tribunal/tjsc/pedido-certidao`
- `tribunal/tjsc/processo`
- `tribunal/tjsp/colegio-recursal`
- `tribunal/tjsp/eproc-lista`
- `tribunal/tjsp/eproc-unificada`
- `tribunal/tjsp/obter-cert-1grau`
- `tribunal/tjsp/obter-certidao`
- `tribunal/tjsp/pedido-certidao`
- `tribunal/tjsp/pedido-civel`
- `tribunal/tjsp/pedido-criminal`
- `tribunal/tjsp/primeiro-grau`
- `tribunal/tjsp/segundo-grau`
- `tribunal/tjsp/selo-digital`
- `tribunal/tjto/cert-judicial`
- `tribunal/trf/cert-unificada`
- `tribunal/trf1/certidao`
- `tribunal/trf1/processo`
- `tribunal/trf2/certidao`
- `tribunal/trf2/processo`
- `tribunal/trf2/processo-eproc`
- `tribunal/trf3/certidao-distr`
- `tribunal/trf3/consulta-publica`
- `tribunal/trf3/obter-certidao`
- `tribunal/trf3/processo`
- `tribunal/trf4/certidao`
- `tribunal/trf5/certidao`
- `tribunal/trf5/processo`
- `tribunal/trf6/certidao`
- `tribunal/trf6/processo`
- `tribunal/trt/processo`
- `tribunal/trt1/ceat`
- `tribunal/trt1/processo`
- `tribunal/trt10/ceat`
- `tribunal/trt10/ceat-digital`
- `tribunal/trt10/processo`
- `tribunal/trt11/ceat`
- `tribunal/trt11/processo`
- `tribunal/trt12/ceat`
- `tribunal/trt12/processo`
- `tribunal/trt13/ceat`
- `tribunal/trt13/processo`
- `tribunal/trt14/ceat`
- `tribunal/trt14/processo`
- `tribunal/trt15/ceat`
- `tribunal/trt15/processo`
- `tribunal/trt16/ceat`
- `tribunal/trt16/processo`
- `tribunal/trt17/ceat`
- `tribunal/trt17/processo`
- `tribunal/trt18/ceat`
- `tribunal/trt18/processo`
- `tribunal/trt19/ceat`
- `tribunal/trt19/processo`
- `tribunal/trt2/ceat`
- `tribunal/trt2/ceat-digital`
- `tribunal/trt2/processo`
- `tribunal/trt20/ceat`
- `tribunal/trt20/processo`
- `tribunal/trt21/ceat`
- `tribunal/trt21/processo`
- `tribunal/trt22/processo`
- `tribunal/trt23/ceat`
- `tribunal/trt24/ceat`
- `tribunal/trt24/processo`
- `tribunal/trt3/ceat`
- `tribunal/trt4/ceat`
- `tribunal/trt4/processo`
- `tribunal/trt5/ceat`
- `tribunal/trt5/processo`
- `tribunal/trt6/certidao`
- `tribunal/trt6/processo`
- `tribunal/trt7/ceat`
- `tribunal/trt7/ceat-digital`
- `tribunal/trt7/processo`
- `tribunal/trt8/ceat`
- `tribunal/trt8/processo`
- `tribunal/trt9/ceat`
- `tribunal/trt9/processo`
- 🔒 `tribunal/tse/certidao`
- 🔒 `tribunal/tse/doador-fornecedor`
- 🔒 `tribunal/tse/pje`
- 🔒 `tribunal/tse/situacao`
- 🔒 `tribunal/tse/titulo`
- `tribunal/tst/banco-falencias`
- `tribunal/tst/cndt`
- `tribunal/tst/validacao-cndt`

### DETRAN — `detran/` · 81 slug(s) · 🔒 81 restrito(s)

- 🔒 `detran/ac/veiculo`
- 🔒 `detran/al/infracoes`
- 🔒 `detran/al/licenciamento`
- 🔒 `detran/al/renajud`
- 🔒 `detran/al/veiculo`
- 🔒 `detran/am/licenciamento-anual`
- 🔒 `detran/am/multas`
- 🔒 `detran/am/veiculo`
- 🔒 `detran/ap/crlv`
- 🔒 `detran/ap/veiculo`
- 🔒 `detran/ba/debitos`
- 🔒 `detran/ba/licenciamento`
- 🔒 `detran/ba/multas`
- 🔒 `detran/ba/veiculo`
- 🔒 `detran/ce/certidao-debitos`
- 🔒 `detran/ce/licenciamento`
- 🔒 `detran/ce/multas`
- 🔒 `detran/ce/multas-antiga`
- 🔒 `detran/df/debitos`
- 🔒 `detran/df/veiculo/mobile`
- 🔒 `detran/es/dua`
- 🔒 `detran/es/veiculo`
- 🔒 `detran/go/debitos`
- 🔒 `detran/go/gravame`
- 🔒 `detran/go/veiculo`
- 🔒 `detran/ma/crlv`
- 🔒 `detran/ma/licenciamento`
- 🔒 `detran/ma/multas`
- 🔒 `detran/mg/emissao-dae`
- 🔒 `detran/mg/ipva`
- 🔒 `detran/mg/multas-descritivos`
- 🔒 `detran/mg/multas-extrato`
- 🔒 `detran/mg/pontuacao-cnh`
- 🔒 `detran/mg/publicacao-dano`
- 🔒 `detran/mg/reg-intencao-venda`
- 🔒 `detran/mg/trlav`
- 🔒 `detran/ms/licenciamentos-flex`
- 🔒 `detran/ms/multas`
- 🔒 `detran/ms/multas-flex`
- 🔒 `detran/ms/veiculo`
- 🔒 `detran/mt/crlv`
- 🔒 `detran/mt/veiculo`
- 🔒 `detran/pa/crlv`
- 🔒 `detran/pa/infracoes`
- 🔒 `detran/pa/licenciamento`
- 🔒 `detran/pa/veiculo`
- 🔒 `detran/pb/guia-pagamento`
- 🔒 `detran/pb/licenciamento`
- 🔒 `detran/pe/extrato-geral`
- 🔒 `detran/pe/guias-ipva`
- 🔒 `detran/pe/veiculo`
- 🔒 `detran/pi/multas`
- 🔒 `detran/pi/veiculo`
- 🔒 `detran/pr/cnh`
- 🔒 `detran/pr/crlve`
- 🔒 `detran/pr/licenciamento`
- 🔒 `detran/pr/multas-descritivos`
- 🔒 `detran/pr/multas-extrato`
- 🔒 `detran/pr/veiculo`
- 🔒 `detran/pr/veiculo-completa`
- 🔒 `detran/restricoes`
- 🔒 `detran/rj/grt`
- 🔒 `detran/rj/multas-guias`
- 🔒 `detran/rj/nada-consta`
- 🔒 `detran/rj/veiculo`
- 🔒 `detran/rj/veiculo-apreendido`
- 🔒 `detran/rn/veiculo`
- 🔒 `detran/ro/veiculo`
- 🔒 `detran/rr/debitos`
- 🔒 `detran/rr/gravame`
- 🔒 `detran/rs/cnh`
- 🔒 `detran/rs/guia-pagamento`
- 🔒 `detran/rs/infracoes`
- 🔒 `detran/rs/veiculo`
- 🔒 `detran/sc/download-guia`
- 🔒 `detran/sc/veiculo`
- 🔒 `detran/sp/autenticidade`
- 🔒 `detran/sp/crlve`
- 🔒 `detran/sp/debitos`
- 🔒 `detran/to/crlv`
- 🔒 `detran/to/veiculo`

### Receita Federal — `receita-federal/` · 32 slug(s) · 🔒 7 restrito(s)

- `receita-federal/agenda-tribut`
- `receita-federal/cafir`
- `receita-federal/cnpj`
- `receita-federal/comprovante`
- `receita-federal/cpf`
- `receita-federal/cte`
- `receita-federal/irpf`
- 🔒 `receita-federal/listar-das`
- `receita-federal/mei`
- `receita-federal/nfe`
- `receita-federal/nfse`
- `receita-federal/nfse-emit-det`
- `receita-federal/nfse-emitidas`
- `receita-federal/nfse-rec-det`
- `receita-federal/nfse-recebidas`
- `receita-federal/nirf`
- `receita-federal/perdcomp`
- `receita-federal/pgfn`
- `receita-federal/pgfn/2via`
- `receita-federal/pgfn/2via-list`
- `receita-federal/pgfn/devedores`
- `receita-federal/pgfn/nova`
- `receita-federal/radar`
- `receita-federal/sal/cadastro`
- 🔒 `receita-federal/sicalc/darf`
- 🔒 `receita-federal/simei-dasn`
- 🔒 `receita-federal/simei/mei/eg`
- `receita-federal/simples`
- 🔒 `receita-federal/simples-das`
- 🔒 `receita-federal/simples-dasn`
- 🔒 `receita-federal/simples/mei/eg`
- `receita-federal/situacao`

### CRO — Odontologia regional — `cro/` · 28 slug(s)

- `cro/ac/cadastro`
- `cro/al/cadastro`
- `cro/am/cadastro`
- `cro/ap/cadastro`
- `cro/ba/cadastro`
- `cro/cadastro`
- `cro/ce/cadastro`
- `cro/df/cadastro`
- `cro/es/cadastro`
- `cro/go/cadastro`
- `cro/ma/cadastro`
- `cro/mg/cadastro`
- `cro/ms/cadastro`
- `cro/mt/cadastro`
- `cro/pa/cadastro`
- `cro/pb/cadastro`
- `cro/pe/cadastro`
- `cro/pi/cadastro`
- `cro/pr/cadastro`
- `cro/rj/cadastro`
- `cro/rn/cadastro`
- `cro/ro/cadastro`
- `cro/rr/cadastro`
- `cro/rs/cadastro`
- `cro/sc/cadastro`
- `cro/se/cadastro`
- `cro/sp/cadastro`
- `cro/to/cadastro`

### SINTEGRA — `sintegra/` · 27 slug(s)

- `sintegra/ac`
- `sintegra/al`
- `sintegra/am`
- `sintegra/ap`
- `sintegra/ba`
- `sintegra/ce`
- `sintegra/df`
- `sintegra/es`
- `sintegra/go`
- `sintegra/ma`
- `sintegra/ms`
- `sintegra/mt`
- `sintegra/pa`
- `sintegra/pb`
- `sintegra/pe`
- `sintegra/pr`
- `sintegra/rj`
- `sintegra/rn`
- `sintegra/ro`
- `sintegra/rr`
- `sintegra/rs`
- `sintegra/sc`
- `sintegra/se`
- `sintegra/sp`
- `sintegra/suframa`
- `sintegra/to`
- `sintegra/unificada`

### ECRVSP — `ecrvsp/` · 26 slug(s) · 🔒 10 restrito(s)

- `ecrvsp/atpv/consultar`
- `ecrvsp/atpv/imprimir`
- `ecrvsp/atpv/incluir`
- 🔒 `ecrvsp/docs/baixar-veiculo`
- `ecrvsp/docs/dados-cadastrais`
- 🔒 `ecrvsp/docs/emplacamento`
- 🔒 `ecrvsp/docs/emplacamento-lista`
- `ecrvsp/docs/escolher-placa`
- 🔒 `ecrvsp/docs/imprimir-baixa`
- `ecrvsp/docs/opcoes-placa`
- 🔒 `ecrvsp/docs/segunda-via-crv`
- 🔒 `ecrvsp/docs/t-municipio`
- 🔒 `ecrvsp/docs/t-municipio-0`
- `ecrvsp/docs/t-proprietario`
- `ecrvsp/estampagem/autorizacao`
- 🔒 `ecrvsp/multas/placa`
- `ecrvsp/processos/andamento`
- `ecrvsp/processos/crlve`
- `ecrvsp/processos/licenciamento`
- 🔒 `ecrvsp/restricoes/detran`
- `ecrvsp/restricoes/renajud`
- `ecrvsp/veiculos/base-outros`
- `ecrvsp/veiculos/base-sp`
- `ecrvsp/veiculos/bin`
- `ecrvsp/veiculos/gravames`
- 🔒 `ecrvsp/veiculos/motor`

### MPT — `mpt/` · 25 slug(s)

- `mpt/ac/cnf`
- `mpt/al/cnf`
- `mpt/am/cnf`
- `mpt/ap/cnf`
- `mpt/ba/cnf`
- `mpt/ce/cnf`
- `mpt/cnf/unificada`
- `mpt/df/cnf`
- `mpt/es/cnf`
- `mpt/go/cnf`
- `mpt/ma/cnf`
- `mpt/mg/cnf`
- `mpt/ms/cnf`
- `mpt/mt/cnf`
- `mpt/pb/cnf`
- `mpt/pe/cnf`
- `mpt/pi/cnf`
- `mpt/pr/cnf`
- `mpt/rj/cnf`
- `mpt/rn/cnf`
- `mpt/rs/cnf`
- `mpt/sc/cnf`
- `mpt/se/cnf`
- `mpt/sp/campinas/cnf`
- `mpt/sp/cnf`

### Contas de concessionária — `contas/` · 23 slug(s) · 🔒 23 restrito(s)

- 🔒 `contas/cemig/download`
- 🔒 `contas/cemig/download-pro`
- 🔒 `contas/cemig/obter-instalacoes`
- 🔒 `contas/comgas/download-seg-via`
- 🔒 `contas/cpfl/download`
- 🔒 `contas/cpfl/download-ocr`
- 🔒 `contas/cpfl/link`
- 🔒 `contas/cpfl/link-ocr`
- 🔒 `contas/enel/ce/download`
- 🔒 `contas/enel/rj/download`
- 🔒 `contas/enel/rj/download-ocr`
- 🔒 `contas/enel/rj/instalacoes`
- 🔒 `contas/enel/sp/download`
- 🔒 `contas/enel/sp/download-ocr`
- 🔒 `contas/enel/sp/gestao-imob`
- 🔒 `contas/light/download`
- 🔒 `contas/light/download-cep`
- 🔒 `contas/light/download-cep-ocr`
- 🔒 `contas/light/download-ocr`
- 🔒 `contas/neoenergia/download`
- 🔒 `contas/neoenergia/download-ocr`
- 🔒 `contas/sabesp/download-conta`
- 🔒 `contas/sabesp/lista-instal`

### Portal da Transparência — `portal-transparencia/` · 15 slug(s)

- `portal-transparencia/auxilio`
- `portal-transparencia/bolsa`
- `portal-transparencia/bpc`
- `portal-transparencia/busca`
- `portal-transparencia/ceaf`
- `portal-transparencia/ceis`
- `portal-transparencia/cepim`
- `portal-transparencia/cnep`
- `portal-transparencia/convenios`
- `portal-transparencia/leniencia`
- `portal-transparencia/peti`
- `portal-transparencia/repasse`
- `portal-transparencia/safra`
- `portal-transparencia/seguro`
- `portal-transparencia/servidor`

### SENATRAN — `senatran/` · 12 slug(s) · 🔒 12 restrito(s)

- 🔒 `senatran/advertencia-escrito`
- 🔒 `senatran/boleto-infracao`
- 🔒 `senatran/crlv`
- 🔒 `senatran/download-infracao`
- 🔒 `senatran/exame-toxicologico`
- 🔒 `senatran/infracoes`
- 🔒 `senatran/meus-veiculos-comp`
- 🔒 `senatran/meus-veiculos-info`
- 🔒 `senatran/meus-veiculos-posse`
- 🔒 `senatran/recall`
- 🔒 `senatran/validar-cnh`
- 🔒 `senatran/veiculo`

### ANTT — `antt/` · 9 slug(s) · 🔒 1 restrito(s)

- `antt/frete-piso-minimo`
- `antt/produtos-perigosos`
- 🔒 `antt/sifama/boleto-2via`
- `antt/sifama/consultar-multas`
- `antt/sifama/download-auto`
- `antt/sifama/lista-autos`
- `antt/transportador`
- `antt/tric`
- `antt/veiculo`

### DER — `der/` · 9 slug(s) · 🔒 6 restrito(s)

- `der/ba/nada-consta`
- `der/pr/certidao-debitos`
- `der/pr/cnd`
- 🔒 `der/sp/autuacoes`
- 🔒 `der/sp/dare`
- 🔒 `der/sp/indicacao`
- 🔒 `der/sp/indicacao-pesquisa`
- 🔒 `der/sp/multas`
- 🔒 `der/sp/penalidades`

### Junta Comercial SP — `junta-comercial/` · 9 slug(s)

- `junta-comercial/sp/cli`
- `junta-comercial/sp/completa`
- `junta-comercial/sp/download-dc`
- `junta-comercial/sp/ficha`
- `junta-comercial/sp/lista-dcs`
- `junta-comercial/sp/nire`
- `junta-comercial/sp/nire-socio`
- `junta-comercial/sp/redesim/acp`
- `junta-comercial/sp/simplifica`

### Registradores — ARISP — `registradores/` · 8 slug(s)

- `registradores/certid/download`
- `registradores/certid/pedido`
- `registradores/certid/recibo`
- `registradores/info-conta`
- `registradores/matric/download`
- `registradores/matric/lista`
- `registradores/matric/pedido`
- `registradores/matric/recibo`

### PGE — Procuradorias estaduais — `pge/` · 7 slug(s)

- `pge/ba/divida-ativa`
- `pge/ce/divida-ativa`
- `pge/mt/divida-ativa`
- `pge/rj/divida-ativa`
- `pge/sp/cndt`
- `pge/sp/divida-ativa`
- `pge/sp/emissao-gare`

### CNJ — `cnj/` · 5 slug(s)

- `cnj/improbidade`
- `cnj/mandados-prisao`
- `cnj/seeu/processos`
- `cnj/serventias-extrajud-lista`
- `cnj/serventias-extrajudiciais`

### INCRA — `incra/` · 5 slug(s)

- `incra/coordenadas`
- `incra/sigef/detalhes-parcela`
- `incra/sigef/parcelas`
- `incra/sigef/planta`
- `incra/sigef/requerimentos`

### INPI — `inpi/` · 5 slug(s)

- `inpi/marcas`
- `inpi/marcas-processo`
- `inpi/marcas-processo-resumida`
- `inpi/marcas-titular`
- `inpi/patentes`

### TCU — `tcu/` · 5 slug(s)

- `tcu/cni`
- `tcu/cnp`
- `tcu/consolidada-pj`
- `tcu/inabilitados`
- `tcu/inidoneos`

### ANP — `anp/` · 4 slug(s)

- `anp/base-distribuicao`
- `anp/instalacoes-simp`
- `anp/postos`
- `anp/revendas`

### Antecedentes criminais — `antecedentes-criminais/` · 4 slug(s)

- `antecedentes-criminais/mg`
- `antecedentes-criminais/pf/emit`
- `antecedentes-criminais/pf/val`
- `antecedentes-criminais/sp`

### CAR — Cadastro Ambiental Rural — `car/` · 4 slug(s)

- `car/demonstrativo`
- `car/demonstrativo-pdf`
- `car/download-shapefile`
- `car/imovel`

### Correios — `correios/` · 4 slug(s)

- `correios/cep`
- `correios/completa-cep`
- `correios/rastreamento`
- `correios/restricoes-entrega`

### IBAMA — `ibama/` · 4 slug(s)

- `ibama/autuacoes`
- `ibama/certidao-debitos`
- `ibama/certidao-embargos`
- `ibama/certificado-regularidade`

### ANVISA — `anvisa/` · 3 slug(s)

- `anvisa/bulario-eletronico`
- `anvisa/empresas`
- `anvisa/processo`

### CVM — `cvm/` · 3 slug(s)

- `cvm/participante`
- `cvm/processo-administrativo`
- `cvm/sancionadores`

### DNIT — `dnit/` · 3 slug(s) · 🔒 2 restrito(s)

- `dnit/identificacao-condutor`
- 🔒 `dnit/infracoes`
- 🔒 `dnit/infracoes-cnpj`

### e-CAC — `ecac/` · 3 slug(s) · 🔒 1 restrito(s)

- `ecac/caixa-postal`
- 🔒 `ecac/dctf-web`
- `ecac/perdcomp`

### INMETRO — `inmetro/` · 3 slug(s)

- `inmetro/cronotacografo`
- `inmetro/cronotacografo-cert`
- `inmetro/instrumentos/vc-tanque`

### MPF — `mpf/` · 3 slug(s)

- `mpf/amazonia-protege`
- `mpf/certidao-negativa`
- `mpf/processos`

### MTE — `mte/` · 3 slug(s)

- `mte/certidao-debitos`
- `mte/processo-empregador`
- `mte/transparencia-salarial`

### SUSEP — `susep/` · 3 slug(s)

- `susep/administradores`
- `susep/corretores`
- `susep/empresas`

### Conselho Federal de Medicina — `cfm/` · 2 slug(s)

- `cfm/cadastro`
- `cfm/estabelecimento`

### CGU — `cgu/` · 2 slug(s)

- `cgu/cnc-tipo1`
- `cgu/cnc-tipo2`

### COREN — `coren/` · 2 slug(s)

- `coren/pr/cadastro`
- `coren/sp/cadastro`

### CRF — Farmácia regional — `crf/` · 2 slug(s)

- `crf/go/cadastro`
- `crf/sp/cadastro`

### DPRF — `dprf/` · 2 slug(s)

- `dprf/nada-consta`
- `dprf/nada-consta/multas-pagas`

### FGTS — `fgts/` · 2 slug(s) · 🔒 2 restrito(s)

- 🔒 `fgts/guia`
- 🔒 `fgts/guia-rapida`

### IBGE — `ibge/` · 2 slug(s)

- `ibge/area-territorial`
- `ibge/codigo-municipio`

### IEPTB / CENPROT — `ieptb/` · 2 slug(s)

- `ieptb/protestos`
- `ieptb/protestos/detalhes-sp`

### Laudos veiculares — `laudos-veiculares/` · 2 slug(s) · 🔒 2 restrito(s)

- 🔒 `laudos-veiculares/dekra/ecv`
- 🔒 `laudos-veiculares/dekra/lcd`

### PRF — `prf/` · 2 slug(s) · 🔒 1 restrito(s)

- 🔒 `prf/debitos`
- `prf/infracoes`

### SEMA — `sema/` · 2 slug(s)

- `sema/mt/apf`
- `sema/pa/ldi`

### SIT — `sit/` · 2 slug(s)

- `sit/caepi`
- `sit/trabalho-escravo`

### SNCR — `sncr/` · 2 slug(s)

- `sncr/ccir`
- `sncr/imoveis`

### ANATEL — `anatel/` · 1 slug(s)

- `anatel/celular-legal`

### B3 — `b3/` · 1 slug(s)

- `b3/participantes`

### Banco Central — `bcb/` · 1 slug(s)

- `bcb/valores-receber`

### Bombeiros — `bombeiros/` · 1 slug(s) · 🔒 1 restrito(s)

- 🔒 `bombeiros/rj/taxa-incendio`

### Buscador — `buscador/` · 1 slug(s)

- `buscador/google`

### Cadastur — `cadastur/` · 1 slug(s)

- `cadastur/prestadores`

### CADE — `cade/` · 1 slug(s)

- `cade/processos`

### Caixa — FGTS — `caixa/` · 1 slug(s)

- `caixa/regularidade`

### CARF — `carf/` · 1 slug(s)

- `carf/processo`

### CENPROT SP — `cenprot-sp/` · 1 slug(s)

- `cenprot-sp/protestos`

### Conselho Federal de Biomedicina — `cfbm/` · 1 slug(s)

- `cfbm/cadastro`

### Conselho Federal de Contabilidade — `cfc/` · 1 slug(s)

- `cfc/cadastro`

### Conselho Federal de Farmácia — `cff/` · 1 slug(s)

- `cff/cadastro`

### Conselho Federal de Medicina Veterinária — `cfmv/` · 1 slug(s)

- `cfmv/cadastro`

### Conselho Federal de Odontologia — `cfo/` · 1 slug(s)

- `cfo/cadastro`

### Conselho Federal de Psicologia — `cfp/` · 1 slug(s)

- `cfp/cadastro`

### Cidadão MG — `cidadao-mg/` · 1 slug(s) · 🔒 1 restrito(s)

- 🔒 `cidadao-mg/veiculos/trans-prop`

### COMPROT — `comprot/` · 1 slug(s)

- `comprot/processo`

### CRCP — `crcp/` · 1 slug(s)

- `crcp/certificado`

### Dataprev — `dataprev/` · 1 slug(s)

- `dataprev/fap`

### DPVAT — `dpvat/` · 1 slug(s) · 🔒 1 restrito(s)

- 🔒 `dpvat/guia`

### GIT Cidadão PR — `git-cidadao-pr/` · 1 slug(s) · 🔒 1 restrito(s)

- 🔒 `git-cidadao-pr/multas`

### ICIJ — `icij/` · 1 slug(s)

- `icij/offshore-leaks`

### InfoSimples — conta — `infosimples/` · 1 slug(s)

- `infosimples/certificado`

### MDA / SEAD — `mda/` · 1 slug(s)

- `mda/sead/dap`

### Ministério Público estadual — `mp/` · 1 slug(s)

- `mp/sp/inquerito-civil`

### MPA — `mpa/` · 1 slug(s)

- `mpa/pesq-brasil`

### OFAC — `ofac/` · 1 slug(s)

- `ofac/sancoes`

### ONR — `onr/` · 1 slug(s)

- `onr/mapa-registro-imoveis`

### ONU — `onu/` · 1 slug(s)

- `onu/sancoes`

### Pedágios — `pedagios/` · 1 slug(s) · 🔒 1 restrito(s)

- 🔒 `pedagios/pedagio-digital`

### Polícia Federal — `pf/` · 1 slug(s)

- `pf/regularidade-empresa`

### Polícia Militar — `pm/` · 1 slug(s)

- `pm/sp/licenca-bombeiros`

### Registro Civil — `registro-civil/` · 1 slug(s)

- `registro-civil/val-cert-eletr`

### SERPRO — `serpro/` · 1 slug(s)

- `serpro/radar/veiculo`

### SICONFI — `siconfi/` · 1 slug(s)

- `siconfi/declaracao`

### Sivisa SP — `sivisa/` · 1 slug(s)

- `sivisa/sp`

### TCE — `tce/` · 1 slug(s)

- `tce/sp/certidao-apenados`

### Tesouro Nacional — `tesouro-nacional/` · 1 slug(s)

- `tesouro-nacional/capag`

