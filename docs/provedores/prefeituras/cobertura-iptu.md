---
status: em-andamento
atualizado: 2026-12-01
owner: Claude
tags: [prefeituras, iptu, cobertura, sudeste, censo]
---

# Certidão de IPTU: cobertura e fila do Sudeste

[Visão geral das prefeituras](README.md) · [Tributos Web](tributos-web.md) · [Smokes](smokes.md)

Objetivo (Felipe, 29/11/2026): vender a certidão de IPTU do imóvel (`cnd_imovel_municipal`) com a
maior cobertura possível, Sudeste primeiro. A fila anda por **habitantes ganhos por robô**: um
driver de sistema compartilhado abre todas as cidades dele; cidade com sistema próprio custa um
robô inteiro. Cidade só abre com emissão real ([smokes](smokes.md)).

## Onde estamos (29/11/2026)

Sudeste: 1.668 municípios, 89 mi hab. Abertas: São Paulo, Rio de Janeiro, Campinas, Sorocaba, Mauá, Vitória, Niterói, Jacareí, Nilópolis, Japeri, Montes Claros, Araruama, Belo Horizonte, Vila Velha,
20 cidades do Betha (30/11/2026: Divinópolis, Ibirité, Atibaia, Varginha, Resende, Araras, Barbacena,
Itaúna, Alfenas, Formiga, Batatais, Lagoa da Prata, Socorro, Santa Fé do Sul, Jardinópolis, Serrana,
Cachoeiras de Macacu, Cláudio, Pinheiral, Santa Rosa de Viterbo) e 8 do Conam (Ferraz de Vasconcelos, Poá,
Caieiras, Itapeva, Porto Ferreira, Santa Rita do Passa Quatro, Igaraçu do Tietê, Barra Bonita), 28,3 mi, 31,9%. As 4
maiores cidades somam 25% da população, as 100 maiores 64%, as 300 maiores 82%; as ~1.000 menores,
3,5%.

## Fila

| # | Item | Hab | Robô | Estado |
|---|---|---|---|---|
| ~~1~~ | São Paulo capital | 11,91 mi | nó próprio `rpa-sp-iptu` | **aberta em 29/11/2026** ([sp-certidao-imovel.md](sp-certidao-imovel.md)) |
| ~~2~~ | Rio de Janeiro | 6,73 mi | driver HTTP `rio_certidao_fiscal` | **aberta em 30/11/2026** ([rio-certidao-fiscal.md](rio-certidao-fiscal.md)) |
| 3 | Betha | ~3,3 mi (69 entidades no mapa: 48 pela inscrição, 3 com captcha; 21 pelo código do imóvel) | driver HTTP `betha_cidadao_web` | **20 abertas em 30/11/2026** (1,82 mi), as outras 49 no mapa fechadas até a emissão pelo endpoint (Ribeirão das Neves emite mas o PDF não identifica o imóvel) ([betha-cidadao-web.md](betha-cidadao-web.md)) |
| 4 | Tributos Web com o documento do dono | 1,92 mi (Mogi das Cruzes, Itaquaquecetuba, Cariacica, Sertãozinho, Cubatão) | driver manda o CPF/CNPJ do alvo no campo `{p}cnpj` | hipótese provada em 30/11/2026 (o par inscrição + dono acha o imóvel); falta uma emissão real com imóvel sem débito para abrir ([variante](tributos-web.md#variante-com-o-documento-do-dono-sondada-em-29112026-provada-em-30112026)) |
| 5 | Conam | 1,44 mi (16) | driver HTTP `conam_cidadao` | Ferraz, Poá, Caieiras, Itapeva, Porto Ferreira, Santa Rita do Passa Quatro, Igaraçu do Tietê e Barra Bonita **abertas em 30/11/2026** (~0,61 mi); 6 fechadas até a prova; Praia Grande (reCAPTCHA) e Mairiporã fora ([conam-cidadao.md](conam-cidadao.md)) |
| 6 | Fiorilli | 1,39 mi (37) | novo driver (PrimeFaces, uma instalação por prefeitura, portas e TLS variadas) | sondado em 30/11/2026: o diálogo do imóvel pede o código do cadastro **e o CPF/CNPJ do dono** na maioria (Monte Alto, Garça, Bariri, Itapira, Pedreira…); só 7 pedem só o código (São Joaquim da Barra, Pontal, Serra Negra, Cândido Mota, Bady Bassitt, Brodowski, Guapiaçu, ~0,23 mi); ~10 não respondem do nosso IP ou têm TLS quebrada. Adiado: entra com a decisão do documento do dono (item 4) |
| 7 | Guarulhos | 1,35 mi | próprio (Oracle APEX, `fazenda.guarulhos.sp.gov.br/ords/sirfpmg`, app 2628) | sondado em 30/11/2026: o login pela inscrição (máscara `000.00.00.0000.00.000`) é aberto e lista as certidões, mas a **Certidão de Débito Imobiliário** sai de outro app (`guarulhos.sisvetor.com.br`, app 2843) que pede **CPF/CNPJ e senha** de cadastro no portal. Cadeia TLS incompleta (Thawte TLS RSA CA G1, resolve com `CadeiaIncompleta`). Depende de decidir abrir uma conta da casa |
| 8 | E&L | 1,31 mi (27) | novo driver | sondado em 30/11/2026: o portal (`gpiNN.cloud.el.com.br/ServerExec/acessoBase`) é app GWT, só com navegador; robô com Chrome, esforço maior |
| 9 | Tributos Web, outras variantes | 2,1 mi | ajustes no driver | TLS incompleta (Serra, São Caetano do Sul, Bertioga); identificação antes da aba (Bauru, Hortolândia); versão `/tb` (8 cidades); `portalcidadaotb` (Matão, Nova Odessa, Olímpia) |
| ~~10~~ | Niterói (e-Cidade) | 517 mil | driver HTTP `ecidade_matricula` | **aberta em 30/11/2026** ([ecidade-imovel.md](ecidade-imovel.md)) |
| 10a | Cetil (13: Montes Claros, Araruama, Campo Limpo Paulista…) | 1,14 mi | driver HTTP `cetil_cidadao` | driver no ar, sem captcha; **Araruama e Montes Claros abertas em 30/11/2026** (579 mil); Paraíba do Sul devolve PDF em imagem; as outras 6 só por CPF/CNPJ, com sequência ou fora do ar ([cetil-cidadao.md](cetil-cidadao.md)) |
| 10b | ~~Campinas~~ | 1,19 mi | próprio, driver HTTP `campinas_certidoes_web` com Turnstile sem proxy | **aberta em 01/12/2026** pelo código cartográfico ([campinas-certidoes-web.md](campinas-certidoes-web.md)) |
| 10g | ~~Mauá~~ (GRP da Thema) | 429 mil | driver HTTP `thema_grp`, captcha de imagem | **aberta em 01/12/2026** ([thema-grp.md](thema-grp.md)) |
| 10h | Suzano | 322 mil | app Angular próprio | fora: a certidão exige login e só lista imóvel vinculado ao usuário (sondado em 01/12/2026) |
| 10f | ~~Vitória~~ | 344 mil | sistema tributário próprio (ASP.NET), driver HTTP `vitoria_tributario` | **aberta em 01/12/2026** pela inscrição fiscal, sem captcha ([vitoria-tributario.md](vitoria-tributario.md)) |
| 10e | ~~Sorocaba~~ | 766 mil | portal SIAT da DSF, driver HTTP `dsf_siat` | **aberta em 01/12/2026**, sem captcha ([dsf-siat.md](dsf-siat.md)) |
| 10d | Siap e-Gov (São Gonçalo 960 mil, Jacareí 252 mil, Nilópolis 155 mil, Japeri 102 mil) | 1,47 mi | driver HTTP `siap_egov` | **Jacareí, Nilópolis e Japeri abertas em 01/12/2026** (509 mil), sem captcha; São Gonçalo fechada: 9 imóveis testados, todos com débito ([siap-egov.md](siap-egov.md)) |
| 10c | Outras do e-Cidade (Volta Redonda 280 mil, Maricá 213 mil, Valença, Paty do Alferes) | 0,6 mi | próprio | Maricá, Valença e Paty do Alferes não mostram a certidão do imóvel; Volta Redonda usa outro portal, por sondar |
| 11 | Demais cidades grandes com sistema próprio | 0,5 a 0,9 mi cada | um robô por cidade | lista abaixo |

## Método do censo (29/11/2026)

As 500 maiores cidades do Sudeste (79 mi hab, 89% da população), população IBGE 2026. Para cada
uma: site da prefeitura (endereço conhecido, depois variações de `{cidade}.{uf}.gov.br`), links
com contexto de tributo/IPTU/certidão seguidos até 2 níveis (16 páginas no máximo), e assinatura de
fornecedor por host ou caminho. Só GET de página pública, R$ 0. Sistemas de ISS e nota fiscal
(GISS, ISSNet, Ginfes, SigCorp, Simpliss) ficam de fora: não emitem certidão do imóvel. Limites:
site que não responde ou bloqueia robô fica "sem site"; fornecedor sem assinatura conhecida conta
como "próprio". Evidência bruta no scratchpad da sessão, fora do repositório.

## Sistemas compartilhados por várias prefeituras

Fornecedor achado nos links de tributos/IPTU do site da prefeitura. Não prova que o sistema emite a certidão do imóvel sem login: cada um precisa de sondagem antes de virar driver.

| Sistema | Cidades | Hab | Cidades (maiores primeiro) |
|---|---|---|---|
| Tributos Web (Smarapd/SIL) | 28 | 4,83 mi | Serra/ES, Vila Velha/ES, Mogi das Cruzes/SP, Bauru/SP, Itaquaquecetuba/SP, Cariacica/ES, Hortolândia/SP, Itapevi/SP, São Caetano do Sul/SP, Guarapari/ES, Sertãozinho/SP, Itatiba/SP … |
| Betha | 30 | 2,60 mi | Ribeirão das Neves/MG, Divinópolis/MG, Atibaia/SP, Varginha/MG, Conselheiro Lafaiete/MG, Resende/RJ, Araras/SP, Barbacena/MG, Itaúna/MG, Pará de Minas/MG, Timóteo/MG, Alfenas/MG … |
| Conam | 16 | 1,44 mi | Praia Grande/SP, Ferraz de Vasconcelos/SP, Poá/SP, Caçapava/SP, Caieiras/SP, Mairiporã/SP, Itapeva/SP, Bebedouro/SP, Embu-Guaçu/SP, Porto Ferreira/SP, Cabreúva/SP, Barra Bonita/SP … |
| Fiorilli | 37 | 1,39 mi | Esmeraldas/MG, Itapira/SP, Fernandópolis/SP, Tupã/SP, Mongaguá/SP, São Joaquim da Barra/SP, Monte Alto/SP, Dracena/SP, Pedreira/SP, Santos Dumont/MG, Garça/SP, Pontal/SP … |
| E&L | 27 | 1,31 mi | São Mateus/ES, Passos/MG, Aracruz/ES, Manhuaçu/MG, Viana/ES, Três Corações/MG, Extrema/MG, Marataízes/ES, Almenara/MG, Brumadinho/MG, Castelo/ES, Domingos Martins/ES … |
| Cetil | 13 | 1,14 mi | Montes Claros/MG, Araruama/RJ, Itaperuna/RJ, São Roque/SP, Campo Limpo Paulista/SP, Paraíba do Sul/RJ, Arcos/MG, Santo Antônio de Pádua/RJ, São Pedro/SP, Guariba/SP, Barrinha/SP, Quissamã/RJ … |
| e-Cidade (DBSeller) | 5 | 1,11 mi | Niterói/RJ, Volta Redonda/RJ, Maricá/RJ, Valença/RJ, Paty do Alferes/RJ |
| GIAP | 3 | 921 mil | Carapicuíba/SP, São Carlos/SP, Araraquara/SP |
| WebCidadão (Memory) | 13 | 577 mil | Nova Serrana/MG, Curvelo/MG, Santana do Paraíso/MG, João Pinheiro/MG, Matozinhos/MG, Porteirinha/MG, Piumhi/MG, Carangola/MG, Mutum/MG, Aimorés/MG, Jequitinhonha/MG, Bambuí/MG … |
| Ábaco | 1 | 404 mil | Diadema/SP |
| JLSoft | 4 | 380 mil | Itapetininga/SP, Tatuí/SP, Capão Bonito/SP, Iperó/SP |
| IPM Atende.Net | 4 | 339 mil | Pouso Alegre/MG, Cataguases/MG, Bom Despacho/MG, São José do Rio Pardo/SP |
| TributosNet | 2 | 329 mil | Volta Redonda/RJ, Casimiro de Abreu/RJ |
| CR2 | 2 | 142 mil | Avaré/SP, Itararé/SP |
| Elotech | 1 | 59 mil | Rio Bonito/RJ |
| Cecam | 1 | 54 mil | Piedade/SP |
| Sonner | 1 | 30 mil | Prata/MG |
| GovBR (Thema) | 1 | 29 mil | Conchal/SP |

## Cidades grandes sem sistema compartilhado identificado

248 cidades (54,35 mi) com site lido e nenhum fornecedor reconhecido: quase sempre sistema próprio, um robô por cidade. As 40 maiores:

| # | Cidade | Hab |
|---|---|---|
| 1 | São Paulo/SP | 11,91 mi |
| 2 | Rio de Janeiro/RJ | 6,73 mi |
| 6 | Belo Horizonte/MG | 2,42 mi |
| 13 | Guarulhos/SP | 1,35 mi |
| 14 | Campinas/SP | 1,19 mi |
| 18 | São Gonçalo/RJ | 960 mil |
| 21 | Duque de Caxias/RJ | 866 mil |
| 22 | Nova Iguaçu/RJ | 843 mil |
| 23 | São Bernardo do Campo/SP | 843 mil |
| 24 | Santo André/SP | 784 mil |
| 27 | Sorocaba/SP | 766 mil |
| 28 | Osasco/SP | 761 mil |
| 29 | Ribeirão Preto/SP | 735 mil |
| 30 | São José dos Campos/SP | 729 mil |
| 43 | Campos dos Goytacazes/RJ | 519 mil |
| 54 | Jundiaí/SP | 465 mil |
| 56 | Piracicaba/SP | 443 mil |
| 58 | Betim/MG | 434 mil |
| 60 | Santos/SP | 430 mil |
| 61 | Mauá/SP | 429 mil |
| 78 | Franca/SP | 367 mil |
| 82 | Uberaba/MG | 359 mil |
| 85 | Vitória/ES | 344 mil |
| 86 | São Vicente/SP | 338 mil |
| 88 | Barueri/SP | 336 mil |
| 91 | Taubaté/SP | 323 mil |
| 93 | Suzano/SP | 322 mil |
| 97 | Limeira/SP | 302 mil |
| 100 | Petrópolis/RJ | 295 mil |
| 101 | Guarujá/SP | 295 mil |
| 103 | Sumaré/SP | 292 mil |
| 104 | Cotia/SP | 292 mil |
| 113 | Indaiatuba/SP | 271 mil |
| 118 | Macaé/RJ | 265 mil |
| 125 | Jacareí/SP | 252 mil |
| 128 | Americana/SP | 248 mil |
| 129 | Marília/SP | 248 mil |
| 132 | Magé/RJ | 244 mil |
| 136 | Itaboraí/RJ | 240 mil |
| 137 | Sete Lagoas/MG | 240 mil |

Sondadas: **Campinas** aberta em 01/12/2026 ([campinas-certidoes-web.md](campinas-certidoes-web.md)). **São José dos Campos** (30/11): sistema `iitributario`, pede cadastro e CPF/CNPJ, sem certidão só pela inscrição. **Jundiaí** (30/11): Cijun ASPX (`web21.cijun.sp.gov.br/PMJ/SW/`), pede número do contribuinte, CPF/CNPJ do dono e reCAPTCHA. As duas entram com a decisão do documento do dono (item 4).

Sem site encontrado pelo censo: 65 cidades (7,86 mi), entre elas Uberlândia/MG, Contagem/MG, Juiz de Fora/MG, Belford Roxo/RJ, São José do Rio Preto/SP, São João de Meriti/RJ, Taboão da Serra/SP, Governador Valadares/MG, Embu das Artes/SP, Cachoeiro de Itapemirim/ES. Precisam de endereço à mão.
