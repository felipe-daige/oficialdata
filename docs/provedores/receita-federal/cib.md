---
status: em-andamento
atualizado: 2026-12-29
owner: OficialData
tags: [provedor, receita-federal, cib, sinter, rpa, imovel]
---

# CIB do imóvel (Cadastro Imobiliário Brasileiro)

[Visão geral](README.md) · [Smokes](smokes.md)

O CIB, Cadastro Imobiliário Brasileiro, é o código nacional do imóvel da LC 214/2025, no formato `AAAAAAA-D`. Toda operação com imóvel urbano
passa a exigi-lo. Nas capitais vale desde 01/2026; nos demais municípios, a partir de 01/2027.

## Origem e acesso (medido em 22/12/2026, R$ 0)

- **Tela:** "Consultar e Gerir Imóveis" da Receita,
  `https://servicos.receitafederal.gov.br/servico/consultar-gerir-imoveis/`. Gratuita, exige gov.br
  Prata ou Ouro. O e-CNPJ da empresa entra.
- **A API do Sinter não serve:** `GET /api/v1/ui/{cib}` do SERPRO é só para prefeitura e cartório
  conveniados. Em 22/12/2026, nenhum revendedor tinha o CIB urbano.
- **Login:** sem sessão, o serviço cai em `https://servicos.receitafederal.gov.br/login/`. O botão
  "Entrar com GovBR" abre um **hCaptcha de grade 3x3**, mesmo com o gov.br vivo no Chrome. Depois
  vem o gov.br: com sessão ele volta sozinho, sem ela pede o Login Único pelo certificado. A sessão
  do portal dura 3.600 s (`/login/api/Usuario/tempoSessaoRestante`). Dentro dela, o login interno
  do serviço (`#/login`, "Entrar com gov.br") entra sem captcha.
- **API da própria tela:** prefixo `/servico/consultar-gerir-imoveis/api/`.
  - `GET cib/{cib}` confirma o CIB: `{cib, cdIncra, idLote, sinter2}`.
  - `GET imovel/urbano/{cib}` traz o cadastro: situação, áreas, tipo, tipologia, ano, endereço,
    município, UF e CEP.
  - **Imóvel rural (25/12/2026):** o CIB unificou o NIRF. Com `cdIncra` preenchido, `GET imovel/urbano`
    volta vazio e o cadastro sai de `GET imovel/rural/cib/{cib}` (8 caracteres; `imovel/rural/incra/{código}`
    aceita o código do SNCR): `incra`, denominação, localização, `areaTotal` em hectares, situação, CIBs,
    municípios com a sede, parcelas, certificação SNCI e `temGeo`. É o cadastro do CAFIR, sem captcha e
    sem o dono. O PDF seria `cib/ecib_rural/{cib}` (não medido).
  - `GET urbano/municipio/{nome}` devolve `{list: [{codigoIbge, nome, siglaUf}]}`.
  - `GET urbano/inscricao/{ibge}/{prefixo}` devolve uma lista de autocompletar com
    `{codigoIbge, inscricao, cib}`.
  - `GET cib/ecib_urbano/{cib}` devolve o PDF do e-CIB. **Deu 500 na medição** ("Ocorreu um erro
    inesperado!", mesmo com todos os cabeçalhos da tela) e fica fora da primeira entrega. A sonda
    diária do atendente diz quando voltar (ver "Atendente no rpa-1").
- **Cabeçalhos:** a tela manda `Authorization: Bearer`, `X-Client-Host` e `X-ID-CLIENT-NAME`. O
  Bearer só existe na memória da aba e some quando a página recarrega. Uma chamada sem esses
  cabeçalhos devolve 500.
  - O início (`#/inicio`, com o mapa) é público e não manda o Bearer. A tela só chama a API com
    ele numa rota protegida: o atendente usa `#/gerenciar-credenciais`. Fora do login interno, a
    rota protegida manda para `#/login`.
- **O que a consulta não mostra:** dono, matrícula, cartório, valor venal e ITBI. A FAQ da Receita
  de 10/07/2026 confirma isso.
- **Cobertura:** Rio de Janeiro e Dourados (IBGE 5003702) já tinham imóveis no CIB. Em 22/12/2026
  até Serra da Saudade/MG, a menor cidade de MG, respondeu com CIB; Piumhi/MG está na lista do Sinter.

## Atendente no rpa-1

- O Chrome do CIB é próprio: display `:98`, perfil `/estado/chromes/cib/perfil`, entrada `cib` em
  `docker/rpa/chromes.json`. Ele é separado do `:93` do MTE para que um robô não derrube o outro.
  Perfil novo: criar a pasta como www-data, lançar uma vez pelo `chrome-perfil.sh`, fechar, gravar
  `devtools.remote_debugging.user-enabled: true` no `Local State` e lançar de novo.
- O processo é o `docker/rpa/ferramentas/cib-atendente.mjs`, lançado pelo `cib-atendente.sh`. O
  religador do host chama esse script quando o batimento envelhece, e o painel mostra a sessão
  `cib` com o sinal `cib_atendente`.
- O login fica em `cib-login.mjs`. O hCaptcha é resolvido pelo 2Captcha (`GridTask`), com
  autorização do Felipe em 22/12/2026. O gov.br usa o mesmo `entrarPeloCertificado` dos outros
  relogins.
  - O livro é **próprio**: `/estado/cib-atendente/relogin-livro.jsonl`, grupo `cib`.
  - O teto é de **R$ 20/mês** (`CIB_RELOGIN_TETO_BRL`), com até **12 logins/dia**
    (`CIB_LOGINS_DIA`) e 10 min entre tentativas.
  - Ele nunca usa o livro do gov.br, cujo teto de R$ 40 é dividido por MTE, SP e PE.
- **Mantém-viva** (pedido do Felipe em 22/12/2026: a sessão não pode cair e, se cair, reloga sozinha).
  Parado, o atendente age a cada 15 min, e já na subida:
  - O Bearer é um JWT de 1 h emitido no login interno. Faltando menos de 20 min, o atendente abre o
    serviço de novo e entra pelo login interno, de graça.
  - Com o Bearer bom, uma chamada leve (`urbano/municipio/Dourados`) renova a sessão do portal, que
    sem atividade cai em 1 h (medido: de 3475 s para 3600 s).
  - Se a chamada disser sessão caída, ou o portal pedir captcha, reloga. O login pago continua sob o
    freio (10 min, 12/dia, R$ 20/mês). Receita lenta (sem resposta em 45 s) não dispara relogin.
  - O batimento fica `ATIVA` enquanto o mantém-viva passa.
- **Sonda do e-CIB (22/12/2026):** uma vez por dia, logo depois de um mantém-viva bom, o atendente
  baixa o e-CIB de `VQ9GCFQ1` (Rio, troca por `CIB_SONDA_ECIB`) com o token que a aba já tem. Nunca
  pede login. Só conta como PDF o corpo que começa por `%PDF-` com HTTP 200; a amostra fica em
  `/estado/cib-atendente/ecib-amostra.pdf` (até 4 MiB). O resultado vai ao batimento (`ecib: {ts,
  ok, status, bytes?, mensagem?}`), a `ecib-sonda.json` (a hora vale depois de reiniciar) e a
  `ecib.jsonl`. Com `ok: true`, o resumo diário do WhatsApp do admin mostra em "Atenção" que a
  Receita voltou a entregar o PDF.
- O religador do host (`/usr/local/bin/rpa-religador.sh`, cópia de `scripts/rpa/rpa-religador.sh`)
  relança o atendente quando o batimento passa de 120 s e o Chrome `:98` quando ele cai. A cópia do
  host foi atualizada com a linha do CIB em 22/12/2026.
- A consulta roda dentro da aba. Um espião instalado por `aoAbrirDocumento` guarda os três
  cabeçalhos que a tela manda, e o atendente só chama a API com eles. O Bearer nunca sai do Chrome.
- **Ritmo:**
  - um pedido por vez, com 2 s entre chamadas;
  - teto de 120 consultas por hora (`CIB_CONSULTAS_HORA`);
  - uma repetição em 5xx ou sem resposta em 45 s (a primeira chamada depois de parado levou 22 s);
  - 500 com a mensagem que a tela trata como sessão inválida (`Token`, `Acesso Inválido`) conta como
    sessão caída;
  - um relogin forçado se vier 401 ou 403 no meio da consulta;
  - portal vivo e a tela sem token por 5 min (`PRESO_RELOGAR_MS`): o atendente sai do portal
    (`/login/logout`) e faz o login pago (R$ 0,06, freio de 12 por dia e R$ 20). Antes disso ele só
    recarrega de graça.
- **Escolha do imóvel:**
  - a cidade é escolhida pela UF e pelo nome igual, sem acento nem caixa, porque há homônimas;
  - a inscrição precisa ser **igual**, comparando só letras e números, porque a lista é de
    autocompletar e `100` traria `1000`.

## Contrato de arquivo (Laravel ↔ atendente)

Raiz `storage/app/private/rpa/cib/`, que dentro do rpa-1 é `/dados/app/private/rpa/cib/`. Toda
escrita é atômica: grava um `.tmp` e depois faz `rename`.

| Arquivo | Conteúdo |
|---|---|
| `pedidos/<id>.json` | `{id, cib}` ou `{id, municipio, uf, inscricao}`, mais `criado_em` e, para jobs, `expira_em` |
| `respostas/<id>.json` | `{id, status, imovel?, municipio_ibge?, mensagem, consultado_em}` |
| `status.json` | batimento a cada 30 s: `{ts, sessao, atendidos, logins_hoje, consultas_hora}` |

- **`status`:**
  - `sucesso`;
  - `nao_encontrado`: CIB desconhecido ou inscrição sem CIB;
  - `cidade_sem_cib`: a cidade ainda não está na lista do Sinter;
  - `indisponivel`: sem sessão, freio do login ou freio por hora; não cobra;
  - `erro`: 5xx repetido ou pedido expirado; o Laravel tenta de novo.
- [x] O `ProcessarConsultaJob` deriva o UUID de lote, tipo e ID do alvo. O primeiro pedido espera
  até 20 s (`consultas.cib.espera_inicial_segundos`). Sem resposta, preserva o arquivo e libera o worker por `consultas.cib.release_segundos`
  (30 s). Nas voltas procura a resposta antes de verificar o batimento ou escrever. O arquivo
  `.json.atendendo` também indica um pedido em curso. A espera não alimenta o disjuntor.
- O prazo de `consultas.cib.espera_total_minutos` (30 min) começa na primeira passagem. O atendente
  usa `expira_em` e preserva respostas do CIB por uma hora. A chamada síncrona sem esse campo
  mantém o descarte após 145 s e espera de até 150 s. A CND Federal mantém seus próprios prazos.
- Sem batimento, o job aguarda o religador por `consultas.cib.atendente_parado_minutos` (10 min).
  Esgotado o prazo de parada (`indisponivel`) ou o total (`expirado`), remove o pedido e encerra
  como falha. No [documento de parceiro](../../plataforma/api/relatorios.md) volta o valor integral.
- Ao publicar, atualizar também o processo do atendente. O lançador `cib-atendente.sh` copia os
  arquivos na partida e não substitui o processo ativo.
- O batimento sai por timer, independente do laço, com `ocupado` durante o atendimento. Assim um
  login de minutos não parece atendente morto ao religador.

## Fonte

- Chave `cib_imovel` (`CibImovelFonte`), provider `receita_cib` (`CibImovelProvider`), etapa
  `imoveis`, órgão `receita_federal`, grupo "Registro de imóveis" da vitrine.
- Entrada: o CIB (`cib`, o mesmo campo do CAFIR, agora rotulado "CIB do imóvel") ou
  `imovel_municipio` + `imovel_uf` + `inscricao_imobiliaria`. Com os dois, vale o CIB. Na tela de
  consulta entra só pelo CIB; cidade e inscrição chegam pela API de documentos.
- Desfechos do provider:
  - `sucesso`: bloco com `cib` (`AAAAAAA-D`), `situacao`, áreas, tipo, endereço, `origem_dados` e
    `aviso_dono`. Área `0` vira ausente ("não informada");
  - `nao_encontrado` e `cidade_sem_cib`: resposta da origem, com a mensagem do atendente;
  - `indisponivel`: `fatal` sem cobrar, "A consulta do CIB está fora do ar agora. Isso não diz
    nada sobre o imóvel. Nada foi cobrado.";
  - `erro`: `retry`.
- Comprovante nosso em ficha (imóvel, endereço, áreas e o aviso do dono).
- Preço na tela: `CONSULTA_CREDITOS_CIB_IMOVEL` (R$ 1,00). Custo do provedor: R$ 0,04 (captcha
  rateado).
- Fonte pública e API `cib-imovel` liberadas após as [provas de 22/12/2026](smokes.md).

## Log

- 25/12/2026: imóvel rural pelo mesmo atendente. CIB com `cdIncra` vai a `imovel/rural/cib/{cib}`; o bloco
  `cib_imovel` ganha `tipo_cadastro: rural`, denominação, área em hectares, código do Incra (o número do CCIR),
  município da sede e certificação, e o resultado da API leva esses campos. Prova R$ 0 em `smokes.md`.
- 24/12/2026: o Sinter passou a dar 403 com o portal vivo (23/12) e o atendente ficava preso, porque
  com o portal vivo ele não chama o login pago. Só voltou com saída manual do portal e reinício. Agora,
  preso por 5 min, ele mesmo sai do portal e entra de novo; se a saída não derrubar a sessão, não paga
  login. Testes no `cib-atendente.test.js`.
- 23/12/2026 | Fila por lote e alvo com retomada tardia, prazo total e espera do religador validados com o atendente simulado.

- 22/12/2026: o CIB entra nos relatórios do imóvel (Posso comprar?, Pronto para anunciar, Kit da
  escritura) quando o pedido traz o código ou a inscrição, e no relatório novo "Meu imóvel está
  regular?" (modo `regular`). O bloco ganhou `logradouro` e `numero` à parte, para a conferência com
  a matrícula ([R2](../../produtos/relatorios/r2-compra-imovel.md#log)).
- 22/12/2026: medição na tela com o e-CNPJ (captcha resolvido pelo Felipe no VNC). Desenho aprovado,
  com o 2Captcha autorizado. PR do atendente e do contrato de arquivo.
- 22/12/2026: fonte `cib_imovel` e API `cib-imovel`, as duas fechadas.
- 22/12/2026: primeira subida no rpa-1. Perfil novo precisa de `devtools.remote_debugging.user-enabled`
  no `Local State` (o mesmo que o clique em chrome://inspect grava) antes do primeiro lançamento, senão
  não há `DevToolsActivePort`. O login lia o botão "Entrar com GovBR" antes de a tela desenhar e
  desistia com 0 rodadas: agora espera até 20 leituras e guarda a foto `sem-botao` se faltar.
- 22/12/2026: a foto `sem-botao` mostrou o motivo real: o botão do portal é
  `<input type="submit" value="Entrar com GovBR">`, sem texto interno. O seletor passou a ler também
  `input[type=submit]` pelo `value`.
- 22/12/2026: primeiro captcha real. A rodada 1 errou ("Por favor, tente novamente") e o hCaptcha trouxe
  grade nova com o mesmo enunciado; a assinatura da grade só lia imagens de `imgs.hcaptcha.com/<id>`,
  saía vazia e a rodada 2 parecia parada. Agora vale o fim da URL (ou do conteúdo embutido), e
  assinatura vazia não encerra o login. Custo da tentativa: R$ 0,04.
- 22/12/2026: segunda tentativa veio com desafio de imagem única ("clique no objeto que quebra o padrão
  da linha"), que o solver de grade não resolve. O login agora pede outro desafio pelo botão de
  recarregar, sem chamar o solver, até 4 vezes; `rodadas` conta só as rodadas pagas.
- 22/12/2026: depois da troca, a posição do iframe foi lida enquanto ele encolhia (520 → 400 px): o
  recorte e os cliques, inclusive o "Verificar", saíram 60 px à esquerda. A posição do desafio só vale
  quando se repete em duas leituras seguidas.
- 22/12/2026: não bastou: o iframe só encolhe quando os ladrilhos da grade nova chegam, depois daquelas
  leituras. A rodada agora relê a posição do iframe com a grade pronta, logo antes de recortar e clicar.
- 22/12/2026: o Felipe fez a verificação em duas etapas pelo VNC no `:98` e marcou "não solicitar de
  novo neste navegador"; o portal passou a entrar. A primeira consulta ainda falhou: o atendente leu a
  URL logo depois de abrir o serviço, quando ela ainda dizia "serviço", e só depois a tela mandava ao
  login interno `#/login`. A preparação da sessão (`prepararSessao`) espera a tela assentar e entra
  pelo login interno, de graça, sempre que a aba cai nele. O botão casa com qualquer espaço entre as
  palavras, e `certificado.sso.acesso.gov.br` conta como gov.br.
- 22/12/2026: a sessão do portal estava viva e o atendente ainda pedia login pago (barrado pelo
  freio). O início do serviço é público e não manda o Bearer, e a rota `#/meus-imoveis` que o
  atendente tentava não existe. A preparação agora vai à rota protegida `#/gerenciar-credenciais`,
  onde a tela manda os três cabeçalhos, e entra pelo login interno de graça quando ela cai em
  `#/login`. O clique do login interno errava o botão porque a posição era lida no meio da rolagem
  (o cabeçalho encolhe); o botão só é clicado quando duas leituras seguidas dão a mesma posição.
  Medido na aba: `cib/VQ9GCFQ1` e `imovel/urbano/VQ9GCFQ1` responderam 200.
- 22/12/2026: a primeira consulta depois do #721 falhou por teto CDP: a chamada à API levou 22 s (as
  seguintes, 0,2 s). A chamada agora desiste em 45 s e a conexão do atendente espera 60 s. Entrou o
  mantém-viva (renova o portal a cada 15 min e o Bearer antes de vencer, reloga se cair), e o
  religador instalado no host ganhou a linha do CIB, que só existia no repositório.
- 22/12/2026: provas em produção (Rio por CIB, Dourados por inscrição, inscrição sem CIB, CIB
  inexistente; R$ 0, ver [smokes](smokes.md)). Fonte `cib_imovel` aberta ao público, API
  `cib-imovel` aberta e provider `receita_cib` na faixa própria da API.
- 22/12/2026: sonda diária do e-CIB no atendente e aviso no resumo diário quando a Receita voltar a
  entregar o PDF.
- 22/12/2026: a primeira troca de token do mantém-viva (08:53 UTC) falhou: depois da recarga a tela
  ficou em branco em `#/gerenciar-credenciais`, sem token, e o atendente chamou o login (sem captcha,
  R$ 0, mas contou no freio do dia). Medido em seguida: a cada recarga com o portal vivo a tela pede
  um JWT novo sozinha; o que faltou foi esperar a Receita (até 22 s). A rota protegida espera até
  30 leituras, a preparação recarrega mais uma vez de graça quando o portal está vivo e a tela veio
  sem token, e com o portal vivo o login pago não é mais chamado.
- 29/12/2026: o resultado da consulta passou a mostrar a ficha do CIB, urbano e rural. A chave estava
  fora de `ResultadoDetalhePresenter::ORDEM`, então o dado ficava guardado e a tela não o exibia.
