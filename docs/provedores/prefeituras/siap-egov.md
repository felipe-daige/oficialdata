---
status: em-andamento
atualizado: 2026-12-01
owner: Claude
tags: [provedor, contrato, prefeituras, iptu, siap, geosiap]
---

# Siap e-Gov (GeoSiap): certidão de débitos do imóvel pela inscrição (IPTU)

[Visão geral das prefeituras](README.md) · [Catálogo](catalogo-operacional.md) · [Smokes](smokes.md) · [Cobertura](cobertura-iptu.md)

Atende a chave `cnd_imovel_municipal` (`sistema` `siap_egov` no mapa `consultas.cnd_imovel_municipal.municipios`),
pelo roteador `prefeitura_imovel`. Código: `App\Services\Consultas\Providers\SiapEgovImovelProvider`. Cidade nova =
uma linha do mapa com a `base_url` até `/websis`.

## Origem

`{base}/siapegov/arrecadacao/baw/certidao.php` (PHP, ISO-8859-1), uma instalação por prefeitura. Gratuito e sem
login. Captcha de imagem (4 letras e números) só em São Gonçalo.

## Fluxo (medido em 01/12/2026)

1. GET `certidao.php`: campo `inscricao`. Com captcha, `captcha[id]` e a imagem em `{base}/captcha/images/{id}.png`.
2. Só com captcha: POST `{base}/_comum/valida_captcha.php` (`captcha[input]`, `captcha[id]`) → JSON `valido`.
3. POST `ajax_busca_imoveis_empresas.php` (`inscricao`, `cpf_cnpj` vazio, `tipo_certidao=imob`, `captcha[id]`):
   "Não foram localizados imóveis…" → `nao_encontrado`; ou o link `emitirCertidao.php?inscricao={n}&imob=1`.
4. GET do link. 🔴 Exige o `Referer` do formulário: sem ele a resposta é "Acesso inválido".
5. Desfecho, por prefeitura:

| Cidade | Sem débito | Com débito |
|---|---|---|
| Jacareí | PDF (`/relatorios/…`), negativa | PDF, positiva |
| Nilópolis | certidão em HTML na página (`<div class="content">`) | aviso "Foi localizado débito pendente… Não é possível emitir" → positiva sem documento |
| Japeri | (não vista) | certidão em HTML, positiva |
| São Gonçalo | (não vista) | PDF de **aviso** "Constam débitos anteriores que impedem a geração" → positiva sem documento |

O relatório devolveu `{"status":500}` em 2 de 5 pedidos seguidos e saiu na repetição: o driver tenta até 3 vezes.

## Dado pessoal na origem

🔴 A lista (passo 3) mostra o nome do dono, e a página de emissão (passo 4) traz, num comentário HTML de depuração,
nome, CPF/CNPJ e dívida do dono, além de um token do servidor de relatórios no endereço do PDF. O driver não lê,
não coleta e não registra nada disso: remove os comentários antes de ler a página, coleta só o formulário e não põe
o endereço do relatório em log. O relatório só é buscado no host da própria prefeitura, por HTTPS (São Gonçalo o
escreve em `http://`).

## Número pedido

Inscrição só com dígitos, com os zeros à esquerda (`InscricaoImobiliaria`): Nilópolis acha `00148480` e não acha
`430694`; Japeri acha `100920` e não acha `0100920`. Tamanhos vistos: Jacareí 18, São Gonçalo 9, Nilópolis 8,
Japeri 6.

## Documento

`Certidão Negativa|Positiva de Débitos`, `Número (da Certidão): n/aaaa`, "emitida em dd/mm/aaaa", "Válida até
dd/mm/aaaa" (30 dias em Jacareí, 60 em Nilópolis, 90 em Japeri), "Código de Controle da Certidão". Jacareí mascara o
dono no PDF ("AND***"); Nilópolis e Japeri imprimem o nome. O HTML vira PDF aqui, com o CSS da própria página e o
brasão embutido, sem rede.

🔴 Trava: a inscrição pedida tem de estar no campo da inscrição do documento, e o link emitido tem de ser o dela.
São Gonçalo não imprime a inscrição no aviso: ali vale o link.

## Estado

**Jacareí, Nilópolis e Japeri abertas** em 01/12/2026, com certidão real pelo driver em produção, R$ 0 ([smokes](smokes.md)).
**São Gonçalo** (960 mil) fechada: 9 imóveis de anúncio, os 9 com débito; a certidão emitida ainda não foi vista.
