---
status: concluido
atualizado: 2026-12-14
owner: OficialData
tags: [provedor, trf6, eproc, processos]
---

> **Memória do tribunal:** [TRF6](README.md) reúne processos, certidões, próximos passos e lacunas. Este diretório mantém o contrato técnico e seu ledger.

# TRF6 — eproc oficial

## Documentos neste diretório

- [Catálogo](eproc-catalogo.md): fontes, graus, portais e custo.
- [Smokes](eproc-smokes.md): ledger de medição e ativação.

## Contrato medido

CNJ `4.06`; fontes separadas por grau. O 1º permanece em `eproc1g.trf6.jus.br/eproc`.
O 2º usa `eproc2g.trf6.jus.br/eproc`, com formulário `externo_controlador.php?acao=processo_consulta_publica`.
Campos: `txtNumProcesso`; ou `txtCpfCnpj` com `rdoTipo=CPF|CNPJ`; `txtInfraCaptcha` e `hdnInfraCaptcha=0`.
Ficha em `processo_seleciona_publica`; link `eventos=true` traz todos os eventos públicos.
O rádio CPF/CNPJ limpa o documento: selecioná-lo ANTES de preencher. OAB não foi medida nesta expansão.

**Medição do 2º em 2026-10-05:** INSS `29979036000140` devolve 1.000 linhas com autor/réu e
texto explícito de teto. `6000019-89.2023.4.06.0000` traz 16 eventos 1–16, relator, colegiado,
valor da causa e data inicial/final de prazo. Nenhum teto do 2º é atribuído ao 1º.

### Transporte do 2º: Chrome honesto, sem conta

HTTP direto recebeu F5/TSPD; emprestar cookies do Chrome permitiu a relação, mas o POST por
número recebeu **Acesso Bloqueado**. Portanto toda navegação do 2º ocorre em Chrome descartável,
`spawn` + `puppeteer.connect`, zero stealth, sem login. O parser e o solver continuam no Laravel.
Cookies nunca saem do Chrome; HTML volta ao `EprocProvider` pela ponte de arquivos privados
`rpa/eproc-transporte/{pedidos,respostas}`. Somente o host, caminho e duas ações públicas do TRF6
2º são aceitos. Até dois navegadores simultâneos; consulta termina e fecha apenas seu navegador,
sessão abandonada vence após 5 minutos, respostas órfãs são removidas após 2 minutos.

`docker/rpa/ferramentas/eproc-transporte.sh` instala/inicia o atendente no container EXISTENTE;
nenhum restart/recreate do RPA. Após restart do RPA, executar novamente esse comando.
Sem batimento recente, `pronta()` é false; ponte sem resposta dá retry sem gastar captcha.
`EPROC_TRF6_2G_HABILITADO` nasce false e foi ligado depois da homologação.

A busca abre até `EPROC_MAX_FICHAS` fichas (25, padrão da família). Completação das demais
fica desligada neste grau: a trilha será lida quando houver acompanhamento por número.
Os limites públicos e eventuais lacunas são preservados; não há chave nem ampliação autenticada.

## Fases e testes

- [x] Medir número, CNPJ, teto, ficha e prazo antes da fonte.
- [x] Fonte, catálogo, órgão, preço, gate e roteamento por grau.
- [x] Fixtures HTML reais e regressões no banco `oficialdata_test_eproc`.
- [x] Ativação por env, recarga de config e renovação dos PIDs dos três workers.

`EprocTrf6SegundoGrauTest` cobre gate/batimento, roteamento, número, relator, prazo, 16 eventos,
relação real de 1.000 e falha sem solver. `docker/rpa/testes/eproc-transporte.test.js` cobre
recusa de destinos/ações não autorizados e rádio que limpa o CNPJ.

## Log de progresso

- 2026-10-05 — 2º grau medido e integrado com transporte honesto exigido pelo F5; gate ligado, fixtures reais, testes e workers conferidos; smokes no ledger. Sem consultas de OAB nem débito de cliente.
- 2026-12-14: log `eproc.captcha_ausente` quando o formulário chega sem captcha (ver seção abaixo). Sem consulta externa paga.

## Bloqueio por dependência local — 19/10/2026

Vigia alimenta o breaker por chave comercial quando a dependência própria está selecionada. Recuperação exige todos os sinais mapeados e só reabre queda do vigia; decisão manual, falha por voto e revenda preservadas. [Mapa/testes](README.md#sessões-e-processos-bloqueiam-a-venda--19102026), sem nova homologação de consulta/emissão.

## Recuperação supervisionada — 20/10/2026

Entrada revalidada via ponte real: HTTP200/formulário, sem busca ou solver. Supervisor comum recupera processo vencido somente com fila e sessões ociosas; nunca reinicia Chrome compartilhado. Prova no ledger.

## Captcha ausente no 1º grau: 14/12/2026

Os lotes 1559 e 1562 (API, CPF, 1º grau) falharam 20 vezes em 4 h com "não foi possível resolver
o código de confirmação", sem comprar nenhum captcha (zero linhas em `provedor_custos` no dia),
sem aviso do 2Captcha (saldo US$ 47,86) e sem erro no atendente da ponte. Logo, a página entregue
pelo Chrome honesto (o 1º grau também passa por ele desde 09/11) não trazia a imagem. Uma
sondagem do formulário pela mesma ponte às 17h SP veio normal: 99.960 bytes, `divInfraCaptcha` e
PNG presentes. Nada da página da falha ficou guardado, então a causa não foi provada.

Desde então `EprocProvider::registrarCaptchaAusente()` grava `eproc.captcha_ausente` (portal,
motivo `sem_div_captcha`/`sem_sitekey`/`sem_imagem`, bytes, título, contagens e até 800
caracteres do bloco do captcha ou do corpo, sem base64 nem script). Falha do solver não gera
esse aviso: o `TwoCaptcha` registra a dele. Vale para toda a família eproc.
