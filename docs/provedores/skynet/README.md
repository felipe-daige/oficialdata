---
status: concluido
atualizado: 2026-08-27
owner: OficialData
tags: [provedor, telegram, investigacao, dados-sensiveis]
---

# Skynet — contrato observado

> Agregador privado acessado pelo `@Skynet07Robot` através da ponte MTProto da OficialData. É
> fonte de **descoberta**, sem fé pública: acha contatos, endereços e relações para aprofundar uma
> investigação, mas não substitui certidão nem documento oficial.

## Transporte e autenticação

O fornecedor não expõe API HTTP. Uma conta de usuário autenticada conversa com o bot pelo
Telegram/MTProto; o container `telegram` encapsula a sessão e oferece à aplicação uma porta HTTP
interna autenticada por `PONTE_TELEGRAM_TOKEN`. A sessão em `/estado/sessao.txt` é credencial e
nunca entra no código ou em fixture.

O `api_id`, o `api_hash` e as chaves RSA públicas dos DCs não são contrato do Skynet. A operação e
as travas anti-flood da ponte vivem em [`../../plataforma/telegram.md`](../../plataforma/telegram.md).

## Contrato medido

- Requisição: mensagem de texto `/comando argumento`, com a grafia exata do catálogo.
- `/nome`: resposta textual em blocos iniciados por `RESULTADO: N`, seguidos de campos em linhas.
  O total é o maior índice observado, não uma linha de total separada.
- `/cpf3`: resposta textual com ficha, endereços, telefones, e-mails e parentes.
- `/placa`: registro único do veículo, com blocos `PROPRIETÁRIO` e `POSSUIDOR` (cabeçalho em caixa
  alta **sem** dois-pontos), restrições numeradas e `EMISSÃO ULTIMO CRV`.
- `/email`: **mesma forma do `/nome`** (`RESULTADO: N` + um bloco por pessoa), com uma diferença que
  quebra o parser se ignorada — a chave do documento é **`CPF/CNPJ`**, não `CPF`. Medido nos dois
  caminhos (1 e 2 resultados) em 2026-08-27.
- `/telefone`: **registro ÚNICO**, sem `RESULTADO`. É o único comando que devolve ENDEREÇO
  estruturado: `LOGRADOURO`, `NÚMERO`, `COMPLEMENTO`, `BAIRRO`, `CIDADE`, `ESTADO`, `CEP`. A chave
  do documento também é `CPF/CNPJ`.
- ⚠️ `SEM INFORMAÇÃO` é o sentinela de vazio do bot em qualquer comando, e vira `null` no parser.
- ⚠️ `• USUÁRIO:` é o rodapé com o nome da NOSSA conta na ponte, não dado do alvo. Fica fora de
  toda estrutura: gravá-lo poria o operador dentro do resultado que o cliente compra.
- Respostas extensas podem chegar em várias mensagens ou como arquivo `text/plain`. A ponte junta
  as partes e só lê anexo textual de até 512 KiB.
- Silêncio após o envio é ambíguo: o plano do fornecedor pode ter sido consumido. A OficialData
  estorna o cliente e assume esse risco.
- Recusa antes do envio (`FLOOD_WAIT`, teto, ponte congelada/desligada) não consome consulta e é
  tratada como não faturada.

Não existe schema versionado pelo fornecedor. O normalizador é testado contra fixtures
sanitizadas em `tests/Fixtures/Skynet/`; mudança de texto deve falhar visivelmente, nunca produzir
uma ficha parcial silenciosa.

## Privacidade e produto

Todo comando de dado pessoal exige a finalidade LGPD declarada e persistida na trilha. O argumento é
mascarado nos logs. Candidatos de `/nome`, quando o caminho é o nó mascarado do canvas, são filtrados
por nome canônico e pela máscara publicada pela Receita antes de chegar à tela. “Possíveis vizinhos”
do `/cpf3` são ruído: não são parseados nem persistidos.

## Comandos ligados no produto (2026-08-27)

Os **cinco** comandos com resposta medida estão no ar, todos a **R$ 1,00** e todos como fonte
sensível com **gate próprio por comando** — ligar um não publica os outros:

| Comando | Chave da fonte | Gate | Onde é vendido |
|---|---|---|---|
| `/cpf3` | `investigativa_cpf` | `SKYNET_CPF_HABILITADO` | vitrine + canvas |
| `/placa` | `confirmacao_veicular` | `SKYNET_PLACA_HABILITADO` | vitrine + oferta no bem |
| `/nome` | `busca_cpf_por_nome` | `SKYNET_NOME_HABILITADO` | vitrine (o canvas usa caminho próprio) |
| `/telefone` | `titular_telefone` | `SKYNET_TELEFONE_HABILITADO` | vitrine + canvas |
| `/email` | `titular_email` | `SKYNET_EMAIL_HABILITADO` | vitrine + canvas |

`/cnpj` segue desligado: existe no catálogo de grafia para integração futura e nunca teve resposta
medida.

🔴 **`busca_cpf_por_nome` tem DOIS caminhos, de propósito, e não é duplicação.** A fonte do catálogo
é a venda avulsa da chamada crua; dentro do canvas quem responde é
`App\Services\Investigacao\BuscarCpfPorNome`, que filtra os candidatos pelos dígitos publicados pela
Receita, confirma sozinho quando sobra um só e grava a identidade em `identidades_declaradas`. O
preço é o MESMO nos dois (R$ 1,00) para que a superfície escolhida não vire arbitragem, e o modal
“ver catálogo” do canvas **esconde** a fonte crua (`InvestigacaoController::CATALOGO_FORA_DO_CANVAS`)
— dois controles para o mesmo clique na mesma tela é o padrão que o produto já rejeitou.

