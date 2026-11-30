---
status: em-andamento
atualizado: 2026-11-30
owner: Claude
tags: [provedor, contrato, prefeituras, iptu, rio-de-janeiro]
---

# Rio de Janeiro: Certidão de Situação Fiscal e Enfitêutica (IPTU)

[Visão geral das prefeituras](README.md) · [Catálogo](catalogo-operacional.md) · [Smokes](smokes.md)

Atende a chave `cnd_imovel_municipal` para imóvel no Rio de Janeiro/RJ (`sistema`
`rio_certidao_fiscal`, chave `rj:rio-de-janeiro` no mapa `consultas.cnd_imovel_municipal.municipios`),
pelo roteador `prefeitura_imovel`. Código:
- `App\Services\Consultas\Providers\RioCertidaoFiscalProvider` (sessão, captcha, espera, PDF);
- `App\Services\Consultas\PrefeituraRio\CertidaoSituacaoFiscalRio` (leitura da página e veredito);
- `App\Support\Consultas\InscricaoImobiliaria` (formato e dígito da inscrição).

## Origem

`https://www2.rio.rj.gov.br/smf/iptucertfiscal/default.asp` (Secretaria Municipal de Fazenda e
Planejamento, ASP clássico). Gratuita, sem login, sem certificado. HTTP puro, sem navegador. A borda
põe cookies `TS…` e só serve o captcha com `User-Agent` de navegador. Esteve em manutenção em 27 e
28/11/2026 e voltou em 30/11.

O documento é a "Certidão de Situação Fiscal e Enfitêutica do Imóvel": nº (`00-9.237.754/2026-3`),
CIB, contribuinte, endereço, inscrição, data, validade de 90 dias, e quatro quadros. **A certidão
sempre sai, com ou sem débito**: o veredito vem dos quadros.

## Fluxo (medido em 30/11/2026)

Cada tentativa é uma sessão nova (cookie de sessão ASP):

1. `GET default.asp`.
2. `GET include/captcha.asp`: BMP 130x25, 7 a 9 caracteres, maiúsculas e minúsculas, com riscos.
3. Leitura pelo 2Captcha (`resolverImagem`, `case`, `min` 7, `max` 9) da imagem ampliada 3x em PNG.
   Leitura fora de 7 a 9 letras e números não é enviada.
4. `POST default.asp` (form, ISO-8859-1): `inscricao` (8 dígitos), `numcertidao` vazio,
   `texto_imagem`, `btConsultar=Consultar`.
5. 🔴 **Espera mínima.** Enviado antes de ~7 s da abertura do formulário, o portal responde
   "Sessão expirada! Favor refazer a consulta!" mesmo com o código certo. Medido com código errado de
   propósito (sem custo): 3 e 6 s dão "Sessão expirada", 8, 10, 12 e 15 s dão "Código digitado não
   confere". O robô espera `espera_minima` (10 s) desde a abertura.
6. A resposta é a própria certidão em HTML. CSS (`css/certidao.css`) e imagens (`imagens/BrasaoG.jpg`,
   `BrasaoP.png`, `assinatura.png`) são baixados na mesma sessão e embutidos no PDF.

## Respostas

| Caso | O que o portal mostra | Desfecho |
|---|---|---|
| Manutenção | "Desculpe o transtorno. Serviço em manutenção! Retornaremos em breve!" no lugar do formulário, status 200 (27 e 28/11 de madrugada, 30/11 de ~01:00 em diante) | `retry` sem pedir captcha |
| Certidão | página com "CERTIDÃO DE SITUAÇÃO FISCAL E ENFITÊUTICA DO IMÓVEL" e "NÚMERO DA CERTIDÃO" | `sucesso` com PDF |
| Código errado | "Código digitado não confere! Favor refazer a consulta!" | nova sessão e novo captcha |
| Envio cedo demais | "Sessão expirada! Favor refazer a consulta!" | nova sessão e novo captcha |
| Dígito errado (`1.721.285-4`) | "Inscrição Imobiliária Inválida!", só DEPOIS do captcha aceito | `nao_encontrado` |
| Outra frase | frase em vermelho | `retry` com `origemRespondeu` e `semRetentativa`, sem veredito |
| Inscrição inexistente com dígito certo | não medido (6 captchas seguidos recusados no `99999997`) | cai em "outra frase" |

## Veredito (status)

- **Positiva**: Quadro I "DÉBITOS INSCRITOS EM DÍVIDA ATIVA" (medido, com "Total a pagar") **ou**
  cota do Quadro II com vencimento antes da data da certidão (medido: carnê 2026 "NORMAL/GUIA SEM
  PAGAMENTO / EM ABERTO", 10 cotas vencidas).
- **Negativa**: Quadro I "NÃO HÁ DÉBITOS INSCRITOS EM DÍVIDA ATIVA", Quadro II sem cota impressa
  (a quitada não sai) e Quadro III vazio (medido).
- **Sem veredito** (`INDETERMINADO`): só cotas a vencer, ou informação complementar no Quadro III
  ("guia inibida", "MP=M/V"), até haver fixture.
- O Quadro IV (foreiro ou não) vai no resultado (`situacao_enfiteutica`), sem mudar o status.

## Regras do provider

- A inscrição impressa na certidão precisa ser a pedida; senão `retry`, nunca entrega.
- 🔴 **Chancela obrigatória.** A observação 08 da certidão diz que ela só vale "com chancela do
  titular da Secretaria Municipal de Fazenda", que é a imagem `assinatura.png`. Sem ela o PDF não é
  entregue (`retry`). CSS e brasões que faltarem não impedem.
- PDF em A4 deitado: em pé, as células de asteriscos alargam a tabela e o dompdf cortava a direita
  (Dívida Apurada, Valor a Pagar e a chancela). Se a página oficial não virar PDF, sai o PDF do
  texto.
- Até `tentativas_captcha` (5) sessões por emissão. Teto de custo: 5 leituras do 2Captcha.
- `codigo_autenticidade` = o próprio nº da certidão: é o que o "Verificar Autenticidade" do
  portal pede.

## Inscrição

7 dígitos + dígito verificador (`1.721.285-3`), enviada com 8 dígitos e zero à esquerda
(`07640188`). O dígito é o Luhn (módulo 10): bate nas quatro inscrições reais vistas em editais da
JFRJ (`1721285-3`, `0688460-5`, `0764018-8`, `0680440-5`). A fonte recusa o dígito errado antes de
gastar captcha.

## Captcha

| Solver | Medido em 30/11/2026 |
|---|---|
| 2Captcha | ~40% de acerto (6 de ~15 aceitos), 5 a 50 s por leitura, às vezes sem resposta |
| CapSolver | 0 de 6: ignora o tamanho e devolve 4 a 6 caracteres |

Custo médio por emissão ~R$ 0,025 (2 a 3 leituras), teto R$ 0,05.

## Estado

**Aberto** na tela, no R2 e na API desde 30/11/2026 (`'ativo' => (bool) env('CND_IMOVEL_RIO_ATIVO', true)`,
chave em `api.cnd_imovel_cidades_provadas`), depois da emissão pelo alvo do endpoint: Negativa
nº 00-9.237.760/2026-5 em 46 s ([smokes](smokes.md)). `CND_IMOVEL_RIO_ATIVO=false` fecha sem deploy.

## Não medido

- Resposta para inscrição inexistente com dígito certo.
- Certidão só com cotas a vencer; Quadro III preenchido; imóvel foreiro com laudêmio.
- Se o portal confere maiúsculas e minúsculas no código.
