---
status: em-andamento
atualizado: 2026-12-01
owner: Claude
tags: [provedor, contrato, prefeituras, iptu, campinas, turnstile]
---

# Campinas, Certidões Web: certidão de débitos do imóvel pelo código cartográfico (IPTU)

[Visão geral das prefeituras](README.md) · [Catálogo](catalogo-operacional.md) · [Smokes](smokes.md) · [Cobertura](cobertura-iptu.md)

Atende a chave `cnd_imovel_municipal` em Campinas/SP (`sistema` `campinas_certidoes_web` no mapa
`consultas.cnd_imovel_municipal.municipios`), pelo roteador `prefeitura_imovel`. Código:
`App\Services\Consultas\Providers\CampinasCertidoesWebProvider`. Sistema próprio da prefeitura: só Campinas.

## Origem

`https://certidoes-web.campinas.sp.gov.br`, PHP, área pública. Gratuito ("Taxa de certidão: GRATUITA"),
sem login. **Cloudflare Turnstile** no formulário, conferido pelo servidor: sem token a resposta é
`ind_carga = I` ("verificação de segurança").

## Fluxo (medido em 01/12/2026)

1. GET `form_negativa_debito.php`: campo `cartografico` (máscara `formataCodCartografico`) e o widget
   `data-sitekey="0x4AAAAAAFOjrVJtVJU1PfSN"` `data-action="certidoes_web"`. O driver lê chave e ação da página.
2. Turnstile pelo CapSolver **sem proxy** (`resolverTurnstileSemProxy`, `AntiTurnstileTaskProxyLess`): o portal
   aceitou o token resolvido fora do nosso IP em todas as tentativas do dia. ~3,5 a 12 s, ~US$ 0,001.
3. POST `validar_negativa_debito.php` com `cartografico`, `cf-turnstile-response`, `enviar=Enviar`,
   `ind_carga=` vazio. A resposta é a mesma página, com o desfecho no campo `ind_carga` e uma caixa de aviso:

   | `ind_carga` | Caixa | Desfecho no driver |
   |---|---|---|
   | `I` | box1, verificação não confirmada | outro captcha (até `tentativas_captcha`, padrão 3), depois `retry` |
   | corpo vazio | (visto uma vez, repetição do mesmo código em sequência) | outro captcha, como o `I` |
   | `C` | box2 "Código Cartográfico não localizado. Favor verificar se o Código digitado está correto." | `nao_encontrado` |
   | `H` | box3 "Não é possível emitir a Certidão de forma automática." + link do Demonstrativo de Débitos | `sucesso`, `emitida=false`, status Positiva, frase da prefeitura |
   | `T` / `U` | box4 "Gerar Certidão" | gera o PDF |
   | `D` | box7 "Responsável pelo imóvel não possui documento cadastrado (CPF/CNPJ)", com "Baixar Documento PDF" | gera o PDF (o portal libera) |
   | outro | | `retry`, página arquivada |

   O `U` emitiu positiva com efeito de negativa; box5 e box6 do portal dizem "Certidão Suspensiva." e
   "Certidão Negativa.", e o driver lê o status do título do PDF, não da letra.
4. GET `geracao/gravar_negativa_debito.php` → `meta refresh` para `imprime_certidao.php` (no mesmo diretório)
   → GET → `application/pdf`.

## Número pedido

**Código cartográfico** do carnê do IPTU, 17 dígitos: folha 4, parâmetro 2, quadra 2, lote 4, bloco 5
(`3412.53.33.0266.01001`). 🔴 Vai **com os pontos**: só dígitos dá `C` ("não localizado") para o mesmo imóvel.
`InscricaoImobiliaria` aceita com ou sem pontos/espaços e devolve a máscara; outro tamanho ou letra é recusado
antes do captcha. No mapa, `'identificador' => 'cartografico'`: a lista da tela, do R2 e da API mostra
"(código cartográfico)".

## PDF

Uma página, texto legível pelo leitor nativo. Título (`CERTIDÃO POSITIVA COM EFEITO DE NEGATIVA DE IMÓVEL`;
negativa e positiva no mesmo lugar), `Código Cartográfico?:` (a extração devolve `?` num caractere sem glifo
antes dos dois-pontos), endereço, loteamento, quadra e lote, `Data de emissão: dd/mm/aaaa, às h:mm horas`,
`Data de Validade: dd/mm/aaaa` (60 dias na emitida), `Assinatura eletrônica: 000452.7822220.261201`, IP do
solicitante (o nosso). **Não traz o nome nem o documento do dono.** Sem número de certidão: a assinatura
eletrônica vai em `codigo_autenticidade`.

🔴 Trava: o código cartográfico do PDF tem de ser o pedido, senão `retry` e nada é entregue.

## Estado

**Aberta** na tela, no R2 e na API desde 01/12/2026 (`sp:campinas` em `api.cnd_imovel_cidades_provadas`).
Prova pelo driver em produção ([smokes](smokes.md)): positiva com efeito de negativa emitida, débito sem
emissão automática e código não localizado. Negativa pura ainda não vista: título diferente dos conhecidos sai
sem status, nunca Negativa por suposição. `CND_IMOVEL_CAMPINAS_ATIVO=false` fecha sem deploy (com
`config:cache` e `queue:restart`).
