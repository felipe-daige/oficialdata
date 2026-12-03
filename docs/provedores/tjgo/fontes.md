---
status: em-andamento
atualizado: 2026-10-08
owner: OficialData
tags: [judicial, tribunal, tjgo]
---

# TJGO — inventário de fontes

[Visão geral](README.md)

## Fontes verificadas no código e runtime

Leitura local em **07/10/2026**, sem chamadas aos tribunais. `pronta()` é requisito operacional,
não veredito de venda, saúde externa ou homologação. Preço/seleção: `CatalogoFontesAvulsas`.

| Fonte / implementação | Provider | Tipo | `pronta()` | Graus declarados | Número / documento / OAB declarados |
|---|---|---|---|---|---|
| [tjgo_projudi_processos](../../../app/Services/Consultas/Fontes/Advocacia/TjgoProjudiProcessosFonte.php) | `projudi_tjgo` | Processos / descoberta | sim (fora da vitrine desde 03/12/2026) | 1, 2 | sim / sim / sim (inscrição completa) |
| [tjgo_projudi_processos_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjgoProjudiPrimeiroGrauFonte.php) | `projudi_tjgo` | Processos / descoberta, 1º grau | sim | 1 | sim / sim / não |
| [tjgo_projudi_processos_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjgoProjudiSegundoGrauFonte.php) | `projudi_tjgo` | Processos / descoberta, 2º grau | sim | 2 | sim / sim / não |

## Verificação externa em 08/10/2026

Na investigação anterior à implementação, as capacidades declaradas não comprovavam sucesso:
número/nome tinham falhas e OAB não estava implementada. A correção posterior está registrada abaixo. CNPJ teve positivo; CPF foi homologado posteriormente com documento autorizado. Naquela investigação inicial, certidões não tinham fonte local. Implementação posterior registrada abaixo.

## Implementação posterior em 08/10/2026

Número/nome corrigidos; OAB tipo 1 integrada por inscrição completa com complemento N/A/B/S.
Smokes finais por fonte/provider: número/CNPJ/nome/OAB positivos, paginação OAB sem captcha novo.
CPF autorizado positivo: 3 processos e controle confirmado. O cadastro genérico guarda complemento e integra carteira GO com limites/checkpoint; prova real limitada registrada abaixo. Sem complemento, GO permanece apenas em DJEN. Ver [contrato](projudi.md).


## Certidões — atualização posterior em 08/10/2026

`TjgoCertidaoFonte` registra seis variantes, provider próprio `tjgo_certidoes`, independente
 dos processos. `certidao_tjgo_{civel|criminal}_2g_{pf|pj}`: quatro negativas automáticas
liberadas após PDF/original reais e conferência de identidade/grau/abrangência. PF exige
nome/CPF/mãe/nascimento, PJ razão/CNPJ; segundo grau sem comarca. Gates individuais e allowlist.
PF 1º cível/criminal também liberadas após PDF/original TODAS AS COMARCAS desde 05/1996; PJ 1º/positivas/guia/manual não homologadas. Emissão grátis na origem,
 operação com até dois captchas; sem prazo de validade fictício e manual estornado.
[Contrato](certidoes.md), [seleção/preço](catalogo-operacional.md) e [provas](smokes.md).

## Carteira OAB — atualização posterior em 08/10/2026

Cadastro com complemento próprio N/A/B/S e integração `CarteiraTribunalOab` → fonte/provider Projudi existentes. Busca somente com letra explícita; GO sempre parcial. Quatro páginas por job, checkpoint transacional e limite total 40; não carimba conclusão em falha/limite. A fonte avulsa permanece inalterada; smoke real limitado comprovado, conforme auditoria posterior abaixo. Sem letra, apenas DJEN. Contrato/provas na [ficha](README.md#cadastro-e-carteira-oab--08102026).


## Consulta por número — atualização posterior em 08/10/2026

CNJ completo tenta ficha pública por GET direto dentro do provider/fonte existentes. Provas
reais gratuita: arquivado 1º com 160 eventos e ativo 2º com 301; normalização completa dessas
amostras. Gate/comercial preservados, fallback contratado se inconclusivo. Não libera
parte/OAB sem captcha, sigilo ou carteira integral. [Contrato](projudi.md#ficha-publica-direta-por-cnj--08102026).

## Auditoria posterior da carteira e publicações — 08/10/2026

As pendências de smoke acima são históricas: carteira pela fila comprovada até 40/130
páginas/562 vínculos; modo final em quatro páginas/59 vínculos, limite explicitamente Parcial.
Carteira integral e descoberta de arquivados continuam sem prova. [Ficha](README.md#auditoria-real-da-carteira-e-oferta--08102026).

Coletor técnico `PublicacoesTjgoTransporte`/`PublicacoesTjgoParser`, CLI
`tjgo:publicacoes-smoke`: 24 publicações por CNJ e paginação comprovadas gratuitamente.
Não há `Fonte`/chave comercial, card ou preço novo. Entrega posterior disponível na ficha do
processo sob demanda, paginada e sem cobrança adicional. Originais e nominal pendentes.
[Contrato](projudi.md#publicacoes-por-cnj--get-gratuito-comprovado-em-08102026).

## Complemento XML oficial por número — 08/10/2026

`ResponsaveisPublicosTjgo` usa operações 74/77 de `/ServicosPublicos` dentro do provider
existente, após confirmar ficha pública por CNJ. Juiz/relator comprovados gratuitamente nos
dois controles; config existente `abrir_responsaveis`, carteira continua dispensada. Sem chave,
preço/gate novo; inconclusivo não derruba ficha. [Contrato/provas](projudi.md#webservices-publicos-oficiais--08102026).

## PROAD administrativo — 08/10/2026

`ProadPublicoTjgoParser`/`ProadPublicoTjgoTransporte` e CLI por número de 15 dígitos,
sem Fonte/provider comercial registrado. Arquivado institucional confirmado: 21 andamentos
datados, 25 metadados, marco sem data; sem original/código, custo ou acervo CNJ. Ferramenta
autenticada gratuita por número entregue, ligada ao acervo; API comercial/card não criados.
[Contrato administrativo](proad.md), sem ampliar fonte Projudi judicial.
