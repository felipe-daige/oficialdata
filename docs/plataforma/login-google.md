---
status: em-andamento
atualizado: 2026-12-30
owner: OficialData
tags: [auth, google, cadastro]
---

# Acesso com Google na OficialData

- [x] Login, entrada do painel da API e cadastro compartilham a opção de continuar com Google quando habilitada.
- [ ] Aplicar o delta de schema, configurar o cliente web e validar a autorização real antes de abrir ao público.

## Ativação

1. Em instalação existente, aplicar o [delta de users](schema.md#login-com-google) antes de ativar. Instalações novas usam a migration inicial.
2. Criar um cliente OAuth do tipo aplicação web para a OficialData. Cadastrar o retorno exato `https://oficialdata.com.br/login/google/retorno`. O servidor monta esse endereço a partir de `APP_URL`. Manter a sessão disponível no retorno GET (SameSite Lax).
3. Configurar `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` e `GOOGLE_LOGIN_ATIVO=true` no ambiente da OficialData. Atualizar o cache de configuração pelo fluxo de deploy autorizado. A Ficha usa credenciais próprias.
4. Com um usuário de teste autorizado, conferir cancelamento, primeiro vínculo, logout, nova entrada pelo Google e retorno ao destino pedido. Conferir também o cadastro, o painel da API e a senha comum. Para desligar, definir `GOOGLE_LOGIN_ATIVO=false` e atualizar o cache. Os vínculos ficam preservados.

Sem os três parâmetros, a interface omite a opção e as duas rotas respondem 404 ao visitante. A ativação por conta ou ambiente deve ser planejada no provedor antes de habilitar a opção pública.

## Fluxo

O botão envia `POST /login/google` com CSRF. O [fluxo de autorização web](https://developers.google.com/identity/protocols/oauth2/web-server) pede apenas `openid email`, com estado e PKCE ligados à sessão por dez minutos. O retorno consome a tentativa. O servidor troca o código, usa o token para ler o [perfil do Google](https://developers.google.com/identity/openid-connect/openid-connect) e descarta o token. Evitar registrar a query do retorno e os corpos das chamadas ao Google.

O vínculo usa o identificador estável `sub` e exige e-mail confirmado pelo provedor e compatível com a conta local. No primeiro acesso, o titular marca a confirmação e entra com senha ou completa o cadastro normal no mesmo e-mail em até 15 minutos. A senha e o aceite dos termos continuam obrigatórios no cadastro. O Google não confirma o e-mail local, não muda saldo ou plano e não cria conta na Ficha. Uma troca efetiva de e-mail no perfil remove o vínculo. Contas suspensas não entram. A troca de senha inicial e as regras de acesso da equipe continuam valendo.

O símbolo do botão vem do [kit oficial do Google](https://developers.google.com/identity/branding-guidelines). A tela usa o SVG local e só contata o Google quando a pessoa inicia a autorização.

## Log

- 30/12/2026 | Código junto com a main atual, ainda desligado. Em produção falta a coluna, o cliente OAuth e a prova real.
- 20/12/2026 | Testes do convite imobiliário no acesso já vinculado e no novo cadastro. A conta da Ficha continua independente e a solicitação da OficialData mantém a aprovação manual.

- 20/12/2026 | Rotas e vínculo preparados na worktree, desativados por padrão. Cobertura simulada em `tests/Feature/Auth/LoginGoogleTest.php`. Credenciais reais e implantação pendentes.
