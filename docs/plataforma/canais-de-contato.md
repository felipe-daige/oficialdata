---
status: concluido
atualizado: 2026-12-21
owner: felipe
tags: [contato, suporte, comercial, landing, lgpd]
---

# Canais de contato

A configuração separa dois canais. Os números de destino podem coincidir.

| Chave | Quem atende | O que chega |
|---|---|---|
| `support.whatsapp_url` · `support.telefone` · `support.contact_label` | Suporte **técnico** (o programador) | Defeito da plataforma: 500, erro crítico, consulta/importação que quebrou |
| `support.comercial_whatsapp_url` · `support.comercial_telefone` · `support.comercial_label` | A **empresa** | Todo o resto: público, venda, cobrança, acesso, LGPD, treinamento, pedido em atendimento |

**A pergunta que decide um ponto novo:** *isso é um DEFEITO nosso?* Se não for — se for preço,
acesso, saldo, dúvida, treinamento ou "cadê meu pedido" — é `comercial_whatsapp_url`.

Antes de 2026-09-10 existia **uma chave só**, e o rodapé da landing, os textos legais, o `llms.txt`,
o JSON-LD, o `/agendar` e o fechamento de plano anual mandavam qualquer visitante para o celular
pessoal. Era esse o sintoma que originou a separação.

## Mapa

### Consulta pública de CNPJ

- [x] A [consulta pública](../produtos/consulta-publica/README.md#contato-da-empresa-consultada)
  mostra somente telefones do cadastro consultado. `NavegacaoPublica::emConsultaCnpj()` verifica
  o caminho mesmo em um erro de rota. O cabeçalho e o rodapé omitem o agendamento, o rodapé
  dispensa os contatos institucionais e o layout não injeta o WhatsApp nem o JSON-LD institucional.
  A regra também cobre a remoção de dados e os erros nesses caminhos.

### Empresa — `comercial_*`

| Superfície | Arquivo |
|---|---|
| Rodapé da landing fora da consulta de CNPJ | `landing_page/partials/rodape-home.blade.php` |
| Termos e Privacidade (público) | `legal/conteudo/{termos,privacidade}.blade.php` |
| `llms.txt` e o `contactPoint` do JSON-LD institucional | `landing_page/llms.blade.php` · `landing_page/partials/identidade-schema.blade.php` |
| `/agendar` (contato comercial) | `landing_page/auth/agendar.blade.php` + `AuthController::showAgendar`/`agendar` |
| ~~Fechamento de plano anual acima do teto do MP~~ | Removido em 2026-10-20: sem teto no Asaas, o anual se assina pela fatura. Sobra o "Fale conosco" de plano sem preço em `autenticado/planos/_cta.blade.php` |
| Conta suspensa no login | `landing_page/auth/login.blade.php` · `AuthController::login` (`support_url`) · `public/js/login.js` |
| Erro inline das telas públicas | `systemSupportConfig` em `landing_page/layouts/{public,auth}.blade.php` |
| Telas de erro 401 · 402 · 404 · 503 | `errors/*.blade.php` — ver [`telas-de-erro.md`](telas-de-erro.md) |
| Solicitação LGPD do titular | `autenticado/privacidade/index.blade.php` |
| Tour guiado / treinamento | `autenticado/layouts/app.blade.php` |
| Pedido de documento aguardando emissão | `autenticado/consulta/partials/_contato-espera.blade.php` · `EmissaoRepresadaNotification` |

### Suporte técnico — `support.whatsapp_url`

| Superfície | Arquivo |
|---|---|
| `/app/suporte` | `autenticado/suporte/index.blade.php` |
| Erro crítico do sistema | `SystemCriticalError` · `autenticado/partials/system-critical-error.blade.php` |
| Falha de consulta, clearance e importação XML | `autenticado/consulta/{historico,nova}.blade.php` · `autenticado/clearance/{buscar,notas-resultado}.blade.php` · `autenticado/importacao/xml.blade.php` |
| Erro inline da área logada | `systemSupportConfig` em `autenticado/layouts/app.blade.php` |
| Telas de erro 429 · 500 | `errors/{429,500}.blade.php` |

## Regras duras

- 🔴 **Nenhum número cravado em blade, controller ou JS.** Antes eram 11 pontos com
  `wa.me/55…` escrito à mão — trocar de número exigia caçar string, que foi exatamente o que
  produziu a mistura. Os únicos literais que sobraram são fallbacks defensivos do canal técnico
  (`SystemCriticalError`, `error-inline.js`), e eles só rodam se a config sumir.
- **A área logada carrega os DOIS canais de propósito.** `/app/planos` expõe o comercial em
  `__WHATSAPP_URL` e o técnico em `systemSupportConfig` na mesma página. Assert de ausência em
  teste precisa mirar a VARIÁVEL, nunca o HTML inteiro.
- **`/app/suporte` é o canal técnico.** Quem chega lá com dúvida de cobrança continua caindo no
  celular do plantão — é o único ponto onde o cliente escolhe o canal errado sozinho.
- ⚠️ **O guardrail do pedido represado agora depende de escalar.** O atalho de
  `_contato-espera` existe (decisão do sócio, 2026-08-13) para que a mensagem do cliente seja o
  SEGUNDO aviso de que o crédito no portal acabou. Ele fala com o comercial: quem atende precisa
  repassar "pedido parado" a quem recarrega o portal.
- **Placeholder de formulário não usa número real.** `criar-conta` e `aceitar-convite` mostravam
  o celular pessoal como exemplo de preenchimento; hoje é a máscara `(00) 00000-0000`.

## Trocar de número

`.env` → `SUPPORT_WHATSAPP_URL`, `SUPPORT_TELEFONE`, `SUPPORT_COMERCIAL_WHATSAPP_URL`,
`SUPPORT_COMERCIAL_TELEFONE`. Os defaults do `config/support.php` já são os números vigentes.

⚠️ `config/` é cacheado em produção: depois de editar, `php artisan config:cache` como `www-data`
em **app, worker e scheduler** — o worker também, porque `EmissaoRepresadaNotification` sai da fila.

## Teste

`tests/Feature/CanaisDeContatoTest.php` guarda a fronteira com um número de sentinela em cada canal.
O assert que importa é o de **ausência**: trocar o link de volta não quebra nada, a página continua
respondendo 200 com o número errado.

## Log de progresso

- 2026-12-21 — Consulta pública de CNPJ sem canais da plataforma. O site institucional preserva os canais comerciais.
