---
status: concluido
atualizado: 2026-12-20
owner: OficialData
tags: [provedor, telegram, investigacao, dados-sensiveis]
---

> **Catálogo e execução (07/10/2026):** [inventário operacional](catalogo-operacional.md), com chaves comerciais e caminhos próprios/revenda. [Todas as origens](../origens.md).

# Skynet — contrato observado

Na investigação, `status_receita` da base privada não determina a situação do CPF. O cartão da consulta omite esse campo para PF. A resposta original fica preservada.

## Cota do Investigação 50 — decisão de 16/12/2026

A consulta investigativa de CPF sai a R$ 5,97 após as 50 localizações do dia, pelo desconto de
70% sobre R$ 19,90 (preço de 18/12/2026; era R$ 9,90). [Contrato da cota](../../plataforma/camada-consultas/cota-diaria.md#investigação-08122026-fase-2).

## Comprovante no relatório e imagens completas — 16/10/2026

- [x] Exportação do lote inclui o comprovante arquivado de `investigativa_cpf` com rótulo de base privada; não muda a regra dos demais sintéticos nem reescreve o original. Comprovante novo recebe imagens de todos os endereços distintos, sem o corte anterior em dois. Ausência de imagem é declarada e não remove o endereço.
- [x] `comprovante_enderecos_ilustrados` registra no resultado os endereços com imagens dentro do comprovante. O relatório só usa essa cobertura se conseguiu incorporar as páginas do arquivo da própria conta; fotos faltantes são preparadas a partir dos endereços salvos. Não repete `/cpf3`; serviço de mapas mantém seus gates, precisão e orçamento.

Log: 16/10/2026 — Exportação e comprovante validados com dados e imagens sintéticos; [registro local](smokes.md#relatório-investigativo-com-imagens--16102026).

## Telefones do comprovante — 16/10/2026

- [x] `InvestigativaCpfFonte::fichasComprovante()` mantém todos os telefones retornados e os formata com `TelefoneBr::formatar`, incluindo DDD e forma atual do celular. A impressão atravessa páginas sem limitar a lista aos cinco registros iniciais da tela. Atalhos de titularidade na tela apenas preenchem o fluxo canônico de Consultas.

Log: 16/10/2026 — PDF sintético com 36 números conferido por extração de texto; sem chamada ao bot ou consumo de plano. [Ledger local](smokes.md#validação-local--16102026).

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
- ⚠️ **São DOIS sentinelas, e eles convivem na mesma resposta (medido em 06/11/2026).** A base
  agregada por baixo também escreve `NULL` literal onde não tem o campo: `• RG: NULL` ao lado de
  `• PROFISSÃO: SEM INFORMAÇÃO`. E ele aparece no MEIO da linha de endereço montada do `/cpf3`,
  no lugar do bairro — `R CERAMICA, 103 - E PROX PANUFICADORA SAO - NULL, SIMOES FILHO-BA
  43700000`. Os dois viram `null`/campo vazio no parser; na linha de endereço sai só a palavra,
  nunca o hífen ou a vírgula, porque `EnderecoTexto::partes()` ancora na posição dos
  separadores. Passando cru, "NULL" era impresso como NOME DE BAIRRO no comprovante arquivado e
  seguia para o geocodificador.
- ⚠️ `• USUÁRIO:` é o rodapé com o nome da NOSSA conta na ponte, não dado do alvo. Fica fora de
  toda estrutura: gravá-lo poria o operador dentro do resultado que o cliente compra.
- Respostas extensas podem chegar em várias mensagens ou como arquivo `text/plain`. A ponte junta
  as partes e só lê anexo textual de até 512 KiB.
- Silêncio após o envio é ambíguo: o plano do fornecedor pode ter sido consumido. A OficialData
  estorna o cliente e assume esse risco.
- Descoberta de identidade por `/cpf3` exige ficha reconhecida e nome antes de considerar a consulta concluída; aviso textual, formato desconhecido ou ficha sem nome devolvem saldo/cota. Regressão local de 14/10/2026, sem nova chamada ao bot.
- Recusa antes do envio (`FLOOD_WAIT`, teto, ponte congelada/desligada) não consome consulta e é
  tratada como não faturada.

Não existe schema versionado pelo fornecedor. O normalizador é testado contra fixtures
sanitizadas em `tests/Fixtures/Skynet/`; mudança de texto deve falhar visivelmente, nunca produzir
uma ficha parcial silenciosa.

## Mensalidade — o provedor é cobrado por MÊS (2026-09-14)

**R$ 40,00 a cada 30 dias, contados do pagamento.** Não há saldo pré-pago, não há custo por chamada
e por isso este provedor não aparece no bloco de caixa do painel: a pergunta dele não é *quanto
ainda temos*, é *até quando podemos consultar*.

🔴 **Vencida, a origem responde um AVISO DE TEXTO no lugar da ficha** — com a mesma cara de um
resultado e nenhuma cara de erro:

```
Seu plano expirou. Por favor, renove o seu plano para continuar utilizando os nossos serviços.
```

Foi o **lote 629 (2026-09-13)**, e o custo de não reconhecer esse texto era invisível: ele caía no
portão de formato (`RespostaSkynet::reconhecida()` → `retry`, não faturada), o cliente era estornado
um a um, as **cinco** fontes seguiam na vitrine e **ninguém era avisado**. Cada tentativa seguinte
gastava mensagem na conta do Telegram — que é onde padrão de uso ruim custa a CONTA, não a mensagem —
e a tela dizia *"tente de novo em alguns minutos"* sobre algo que só volta quando a fatura é paga.

| Peça | Papel |
|---|---|
| `RespostaSkynet::planoExpirado()` | reconhece o aviso; vem ANTES de `naoEncontrado()` e do portão de formato |
| `MensalidadeProvedorService` | trava, avisa e destrava. Fontes derivadas do registry (`provider() === 'skynet'`), nunca de lista à mão |
| `FonteSaudeService::marcarMensalidadeVencida()` / `reabrirSeDerrubadaPelaMensalidade()` | tira e devolve à venda com prefixo próprio no motivo |
| `MensalidadeProvedorAdmin` | e-mail + Telegram de plantão (Bot API, caminho independente da ponte vencida) |
| `provedores:verificar-mensalidades` | lembrete diário (09:05), a partir de 5 dias do vencimento |
| `/app/admin/provedores` | registra o pagamento — é o registro que DESTRAVA as fontes |

Invariantes que não devem ser desfeitas:

- **Quem TRAVA é a resposta do bot, não o calendário.** A validade é estimativa nossa (pagamento +
  30 dias) e o plano de lá pode durar horas a mais; travar por data tiraria da venda uma origem que
  ainda responde. A data **avisa**, a resposta **trava**.
- **`fatal`, não `retry`.** Repetir manda a mesma pergunta para ouvir o mesmo aviso; não entra na
  fila de reteste. `billable: false` → o cliente é estornado.
- **O bloqueio vale nos DOIS caminhos.** A vitrine passa pelo `SkynetProvider`; o canvas da
  investigação chama o `SkynetService` direto. Sem a trava nos dois, metade da plataforma continuava
  mandando pergunta.
- **Um aviso por bloqueio.** `registrarExpiracao()` devolve `false` quando já estava travado — senão
  um lote de 5 fontes mandaria 5 e-mails iguais.
- **O cliente recebe uma SAÍDA**, não um "tente mais tarde": o card mostra que nada foi cobrado e o
  botão *Falar com o administrador* (WhatsApp do suporte técnico).

## Captcha anti-flood — trava, aviso e liberação (13/11/2026)

O bot tem anti-flood próprio, acima do teto da ponte (10/min): **10 perguntas em 56 s** bastaram
para ele responder captcha no lugar da ficha. Textos medidos, todos tratados por
`RespostaSkynet::pediuVerificacao()`:

| Texto | Botões | Significado |
|---|---|---|
| `⚠️ Muitas consultas em pouco tempo. Resolva o captcha para continuar.` | números + `🔄 Trocar captcha` | desafio novo |
| `🔐 Verificação pendente. Resolva o captcha para continuar.` | números + `🔄 Trocar captcha` | desafio ainda aberto |
| `⏳ Verificação pendente. Faça uma consulta novamente em cerca de 2 minutos para receber um novo captcha.` | nenhum | desafio expirou |

Mesma forma da mensalidade (`VerificacaoSkynet`): a primeira resposta de captcha **trava os dois
caminhos** (`SkynetProvider` e `SkynetService`), tira da venda as fontes com `provider() ===
'skynet'` (prefixo `Verificação humana: `) e avisa **uma vez** por e-mail e pelo Telegram de plantão
(`VerificacaoSkynetAdmin`). Consulta travada sai `fatal`, `billable: false`, código
`VERIFICACAO_PENDENTE`. Robô **não** resolve o captcha: quem resolve é gente, no app do Telegram da
conta da ponte.

**Liberação automática:** `skynet:verificacao vigiar` roda a cada minuto, só com a trava (sem ela o agendador nem sobe o processo, desde 23/12/2026), e lê o histórico
do chat (grátis, não envia mensagem). Sinal medido em 13/11: o bot **apaga** a mensagem do desafio
resolvido e mantém a do desafio que só expirou. Libera quando um desafio vigiado some, ou quando o bot
volta a responder normalmente a uma mensagem nossa posterior à trava. Manual:
`php artisan skynet:verificacao liberar` (`status` mostra a trava). Reabre só o que o captcha
derrubou.

## Privacidade e produto

Todo comando de dado pessoal exige a finalidade LGPD declarada e persistida na trilha. O argumento é
mascarado nos logs. Candidatos de `/nome`, quando o caminho é o nó mascarado do canvas, são filtrados
por nome canônico e pela máscara publicada pela Receita antes de chegar à tela. “Possíveis vizinhos”
do `/cpf3` são ruído: não são parseados nem persistidos.

Os endereços do `/cpf3` vêm **sem data**, e a ordem da lista não é por recência: nunca apresentar o primeiro como o mais
recente. Quem responde "endereço mais recente" é a Quod (`cadastro_quod`), que data cada endereço. As duas
fontes se complementam. Na Ficha do Imóvel, `investigativa_cpf` e `busca_cpf_por_nome` entram sem parentes e só para a conta
liberada uma a uma (decisão do Felipe, 18/12/2026, que troca a de 17/12).

## Comandos ligados no produto (2026-08-27)

Os **cinco** comandos com resposta medida estão no ar, todos como fonte sensível (preço de 18/12/2026:
`/cpf3` R$ 19,90 e `/nome` R$ 9,90, na tela e na API; os outros três, R$ 1,00), com
**gate próprio por comando**: ligar um não publica os outros:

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
preço é o MESMO nos dois (R$ 9,90) para que a superfície escolhida não vire arbitragem, e o modal
“ver catálogo” do canvas **esconde** a fonte crua (`InvestigacaoController::CATALOGO_FORA_DO_CANVAS`)
— dois controles para o mesmo clique na mesma tela é o padrão que o produto já rejeitou.


## Log de interface

- [x] 20/12/2026 — Nas buscas diretas de CPF por nome, `DescobrirAlvoRelatorio` mostra a [cota da conta](../../plataforma/camada-consultas/cota-diaria.md#consumo-nas-telas), reserva na confirmação e estorna em falha. O reenvio do mesmo pedido lê o resultado e a oferta atual. Contrato com a origem preservado.

- 2026-12-20 — O Estúdio combina campos da ficha e do quadro por rótulo e valor. Filiação com o mesmo nome e vínculo direto fica em Parentes. A indicação “SEM DESCRIÇÃO.” é omitida da apresentação. Dados de origem preservados.

- 2026-10-11 — R3 reutiliza `/nome` para descoberta opcional do CPF de um sócio do QSA, após preço e finalidade aprovados. Nome exato e máscara publicada filtram os candidatos; identidade exige escolha/declaração explícitas, mesmo com resultado único. Nascimento sugerido ajuda a confirmação cadastral, sem confirmação oficial automática. Contatos/familiares e comprovantes privados ficam fora do anexo patrimonial; não se repete busca nominal durante a geração. Transporte, preço da fonte e contrato preservados; validação sintética, sem chamada ao bot.

- 2026-10-08 — Cadastro da pessoa escolhida no modal nominal de Consultas preserva também sexo no perfil PF durável; `/nome` entrega nome, CPF, nascimento e sexo, sem endereço/contatos. Leituras individual/em lote reutilizam o dado; contrato/transporte inalterados. Validação sintética, sem chamada à origem.

- 2026-10-08 — Consulta por nome inteiramente no modal da etapa Alvos: finalidade e preço antes da busca, escolha explícita do homônimo, criação como Cliente e nascimento persistido para as fontes seguintes. A tela só avança por Escolher fontes após salvar; nenhum lote/fonte é pré-selecionado pela descoberta. Transporte e contrato do provedor preservados; nenhuma chamada externa nesta validação.

## Uso no R3 — 13/10/2026

O PDF de Busca de Bens reaproveita apenas `enderecos` da ficha `investigativa_cpf` do próprio pedido PF, sem repetir `/cpf3`. Endereços permanecem vínculos cadastrais, não matrículas ou propriedade. Anexo patrimonial de sócio continua sem endereços privados. Normalizador, cobrança, gates e transporte inalterados. Teste local no [ledger](smokes.md); composição em [R3](../../produtos/relatorios/r3-busca-de-bens.md).
