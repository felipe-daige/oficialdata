---
status: em-andamento
atualizado: 2026-11-16
owner: Felipe
tags: [produtos, monitoramento-processos, eproc, trf2, jfrj, jfes, federal, expansao, spec]
---

# Spec — eproc do TRF2 (Justiça Federal do RJ e do ES)

> Para o agente que vai implementar. Medido em 2026-10-07. É o **último tribunal da família
> e-SAJ/eproc** fora do ar e fora de outra frente (TRF6, TJTO e TJRS estão com outro agente). Depois
> dele sobram só os militares (TJMMG, TJMRS, STM).
>
> Leia antes de codar, nesta ordem:
> 1. `CLAUDE.md` e a convenção judicial [`docs/provedores/tribunais/README.md`](../../provedores/tribunais/README.md)
>    (desde 2026-10-07: **uma ficha por tribunal** em `docs/provedores/<tribunal>/README.md`, contrato e
>    ledger **por sistema** dentro dela — `<sistema>.md`, `<sistema>-catalogo.md`, `<sistema>-smokes.md`);
> 2. a ficha do tribunal, [`docs/provedores/trf2/README.md`](../../provedores/trf2/README.md), e o
>    inventário [`fontes.md`](../../provedores/trf2/fontes.md);
> 3. [`eproc-direto.md`](eproc-direto.md) (§Adicionar outra instalação, §As armadilhas desta família) e a
>    spec irmã [`eproc-expansao-2026-10.md`](eproc-expansao-2026-10.md) (mesmo rito, Fase 1 já executada);
> 4. os eproc federais no ar: [`trf6/eproc.md`](../../provedores/trf6/eproc.md) (2º grau só passou com
>    Chrome honesto) e [`trf4/consulta.md`](../../provedores/trf4/consulta.md).

## Por que

O TRF2 publica 100% pelo eproc (DJEN, 01–02/10: `eproc.jfrj.jus.br` 119 · `eproc.jfes.jus.br` 78) e
hoje não temos leitura nenhuma da 2ª Região. A única fonte existente, `trf2_processos`, é revenda da
InfoSimples, **desligada desde 2026-07-28** (não `pronta()`, não é `FonteProcessual`; ver o
comentário em `config/advocacia.php` sobre "param publicado não é prova").

## Estado medido (2026-10-07)

### Três instalações, e o host de consulta não é o do link

| instalação | link do DJEN | host da consulta pública (após `302`) | saída |
|---|---|---|---|
| JFRJ — 1º grau, Rio de Janeiro | `eproc.jfrj.jus.br` | `eproc-consulta.jfrj.jus.br/eproc` | ✅ datacenter, `200` 42 KB |
| JFES — 1º grau, Espírito Santo | `eproc.jfes.jus.br` | `eproc-consulta.jfes.jus.br/eproc` | ✅ datacenter, `200` 43 KB |
| TRF2 — 2º grau | `eproc.trf2.jus.br` | `eproc-consulta.trf2.jus.br/eproc` | ✅ datacenter, `200` 42 KB |

Ação: `externo_controlador.php?acao=processo_consulta_publica`. 🔴 A `url` da config é o host FINAL
(`eproc-consulta.*`), nunca o do link: o `302` faz o POST perder a sessão — mesma lição do TJMS 2º
(`-download`), do TJSE (`-down`) e do TJRJ (`eproc2g` × `eproc2g-cp`).

### 🔴 Os nomes dos campos são SORTEADOS a cada carga

Duas cargas seguidas do mesmo formulário, nos três hosts: todo campo de busca muda de nome
(`txtNum52e1418d…` → `txtNum92dd76df…`). Fixos só os de infraestrutura (`hdnInfraCaptcha`,
`hdnInfraPrefixoCookie`, `sbmNovo`, `txtPalavraChaveAssunto`). Casar pelo RÓTULO que precede o
campo, sempre na MESMA carga (sessão) que fará o POST:

| rótulo na página | campo (prefixo + hash sorteado) | tipo |
|---|---|---|
| Nº Processo | `txtNum…` (1º) | texto |
| Chave do processo | `txtNum…` (2º) | texto |
| Chave Documento | `txtNum…` (3º) | texto |
| Nome da Parte | `txtStr…` (1º) + `chk…` "Pesquisa fonética" | texto |
| OAB | `txtStr…` (2º) | texto |
| Pessoa Física / Pessoa Jurídica | `rdo…` (`CPF` / `CNPJ`) | rádio |
| CPF / CNPJ (somente números) | `txt…` (sem sufixo de tipo) | texto |

✅ **Há busca por CPF/CNPJ** — o `mapa-sistemas-tribunais.md` de 2026-09-02 dizia "sem busca por
documento"; a medição era do formulário sem o rádio PF/PJ. Corrigir o mapa ao fechar.

⚠️ Não presumir a ORDEM como contrato: ela é o que se viu hoje. O casamento é pelo rótulo; a ordem
serve só de conferência no teste.

### Captcha

`cf-turnstile` (sitekey `0x4AAAAAABgp8GRc7hqQ66pE`) **e** `txtInfraCaptcha` no mesmo formulário —
o mesmo par do TJRJ/TJSE, que o `EprocProvider` já resolve (CapSolver Turnstile; imagem por
2Captcha). Medir na Fase 1 se o backend valida os dois ou só o Turnstile.

⚠️ Se o token do CapSolver for recusado, o caminho já provado é o Chrome honesto (`spawn` + `connect`,
sem stealth): foi o que destravou o 2º grau do TRF6 (F5) e o TJTO. O transporte por navegador
(`App\Services\Consultas\Eproc\NavegadorTransporte`) estava **sem commit**, sendo editado pelo agente
do TRF6/TJTO, em 2026-10-08 — conferir o estado antes de depender dele.

### O número diz a seção

DJEN, 4 dias, 753 comunicações: o código de origem do CNJ (`OOOO`, posições 17–20) começa com
**`51` → JFRJ (504 de 504)** e **`50` → JFES (223 de 223)**. O 2º grau fica no host do TRF2 e o
recurso MANTÉM o número da origem (36 com `51…`, 1 com `50…`); originário do tribunal vem `0000`.
Sequencial com `5…` é o eproc nativo; `0…` (31 no JFRJ, 7 no JFES) são processos antigos migrados.

> **16/11/2026 — Fases 1 a 3 feitas (~R$ 0,08); no ar.** Número nas três; CNPJ só na JFRJ ([ledger](../../provedores/trf2/smokes.md)). Implementado com UMA fonte por seção no 1º
> grau (`trf2_eproc_rj_primeiro_grau`, `trf2_eproc_es_primeiro_grau`), e não uma fonte que decide o host: o
> `TribunalRouter` já tira da disputa a fonte que declara não reconhecer o número (`FonteReconheceNumero`
> pelo código de origem), e assim não foi preciso ensinar o `EprocProvider` a juntar duas relações. O custo
> é dois cards no 1º grau. Campos sorteados: `campos_sorteados` no portal + `CamposSorteados`. Tudo desligado.

## A decisão de desenho

O CNJ do TRF2 é UM segmento (`4.02`), mas são **três acervos**. O roteador escolhe fonte por
tribunal+grau — então:

1. **1º grau: uma fonte, duas instalações**, escolhidas pelo número (`51…` RJ, `50…` ES), ou duas
   fontes com a regra no roteador. Recomendação: UMA fonte `trf2_eproc_primeiro_grau` que decide o
   host pelo número — o cliente compra "TRF2", não "JFRJ". A regra mora num lugar só.
   (`FonteReconheceNumero` não se aplica: ele resolve DOIS SISTEMAS no mesmo tribunal+grau, como
   e-SAJ × eproc no TJAC/TJMS; aqui é um sistema com duas instalações.)
2. **Busca por CPF/CNPJ e OAB no 1º grau consultam AS DUAS seções** (RJ e ES) e juntam as relações;
   a persistência deduplica por `(user_id, numero_cnj)`. Seção que falhar não pode virar
   "nada consta" da outra — desfecho parcial explícito.
3. **2º grau: `trf2_eproc_segundo_grau`** no host do TRF2.
4. **`trf2_processos` (InfoSimples) fica desligada** e sai da vitrine quando a direta entrar — o
   mesmo desfecho da `tjrj_eproc_processos` (ver `TjrjEprocForaDeVendaTest`).
5. **Foro:** justiça federal não tem comarca no órgão; o campo fica vazio (regra do
   `eproc-direto.md` §armadilhas). Nunca derivar do código de origem.

## Fases

### Fase 1 — medir (antes de qualquer classe)

Para JFRJ, JFES e TRF2-2º grau:

- **por número:** ficha abre? trilha inteira (evento 1 ao último, conferir num processo com > 10
  eventos)? `Data inicial da contagem do prazo` no evento? valor da causa? documentos públicos?
- **por CNPJ** de grande litigante federal (INSS `29979036000140`, Caixa `00360305000104`, União
  `26994558000123` se aceito): relação vem? teto declarado? colunas autor/réu?
- **por OAB** (UF + número com zeros até 6 dígitos; RJ e ES): devolve?
- **captcha:** Turnstile sozinho basta? custo e taxa de acerto; sessão (o hash sorteado amarra o
  POST à carga do formulário).
- **sonda dos nomes sorteados**: confirmar que o rótulo é estável e que o POST com nomes de outra
  carga é recusado (prova de que é preciso ler na mesma sessão).

Chamada paga → `docs/provedores/trf2/eproc-smokes.md` (append-only). Orçamento: até R$ 1,50.

### Fase 2 — implementar

1. `config/consultas.php` → `providers.eproc.portais.trf2` com as três instalações, `habilitado`
   por env (`EPROC_TRF2_1G_HABILITADO`, `EPROC_TRF2_2G_HABILITADO`, **default `false`**), `url`
   (`eproc-consulta.*`), `app` `eproc`, `captcha`, `custo_captcha`, `teto_relacao` só se medido.
2. **Formulário com campos sorteados no `EprocProvider`:** ler o formulário, mapear rótulo → nome,
   postar na mesma sessão. Ativar só para instalação que declarar isso na config (ex.:
   `campos_sorteados => true`); TJMG/TJRJ/TJSC/TJAC/TJMS/TJSE seguem com os nomes fixos. Rótulo não
   encontrado = `retry`, nunca POST com campo errado.
3. Classes estendendo `EprocProcessosFonteBase` (molde: `Trf6EprocProcessosFonte` e
   `Trf6EprocSegundoGrauFonte`), `tribunaisAtendidos() = ['4.02']`.
4. Registro no `AppServiceProvider`, `advocacia.fontes_publicas_liberadas` (em produção a lista vem
   do `.env`), vitrine, esfera `federal`, órgão/logo (`config/orgaos.php`), escada
   `precos_por_plano`, palavras de busca, os dois mapas do `ResultadoDetalhePresenter`. `grep -rn
   trf6_eproc_processos config app` lista os pontos.
5. OAB: incluir em `BUSCA_POR_OAB_MEDIDA` só se a Fase 1 provar.
6. `MigracaoDeSistema`: o TRF2 não tem e-SAJ — nada a fazer, salvo se a Fase 1 achar processo
   migrado de outro sistema (o acervo antigo Apolo).
7. Docs no diretório institucional `docs/provedores/trf2/` (convenção de 2026-10-07):
   `eproc.md` (contrato, incluindo a tabela rótulo → campo), `eproc-catalogo.md`, `eproc-smokes.md`;
   e atualizar a ficha `README.md` (Onde retomar, Log), `fontes.md` e `catalogo-operacional.md`, mais a
   linha do TRF2 na tabela de sistemas de `docs/provedores/README.md`. **Não** criar
   `docs/provedores/trf2-eproc/` (padrão antigo).
8. Vitrine: seguir o padrão atual (um card por fonte). O "card único por tribunal" foi decidido e
   **adiado** (commit `e9105f01`) — não construir aqui.

### Fase 3 — homologar e ligar

Smoke real por número (RJ e ES) e por CNPJ nas duas seções e no 2º grau; trilha conferida contra o
portal; prazo extraído. Ligar = env + `config:cache` (www-data) em app/worker/scheduler +
`queue:restart` e **conferir o PID** dos 3 workers. Desligar a vitrine de `trf2_processos`.

## Critérios de aceite

- [ ] Processo `…51xx` lê o JFRJ, `…50xx` lê o JFES, 2º grau lê o TRF2 — teste com número real de cada.
- [ ] Busca por CNPJ devolve RJ + ES juntos; uma seção fora do ar não apaga a outra.
- [ ] Formulário sorteado: teste com DUAS fixtures reais de cargas diferentes do mesmo host, e um
  teste que garante `retry` quando um rótulo some.
- [ ] Trilha inteira, prazo declarado e valor da causa na ficha.
- [ ] `trf2_processos` fora da vitrine; nenhuma rota de cobrança aponta para ela.
- [ ] Testes com HTML REAL (`tests/Fixtures/`), padrão `tests/Unit/Advocacia/EprocTrf6Test.php`.
- [ ] Docs: `eproc-direto.md` (tabela "O que está no ar"), `mapa-sistemas-tribunais.md` (§Próximos do
  eproc), README da feature (log), `docs/backlog.md` (1 linha), ficha e contrato em
  `docs/provedores/trf2/` (item 7 da Fase 2). Memórias locais apontam para a ficha — não copiar
  tabela de cobertura para elas.

## Regras que já morderam (não negociáveis)

- **A working tree É produção.** Gate desligado por default; nada liga sem a Fase 3.
- **Outra sessão edita a mesma árvore** (o agente do TRF6/TJTO/TJRS mexe no mesmo `EprocProvider` e
  no mesmo bloco de config agora). Releia o arquivo fresco antes de editar; commit só dos próprios
  hunks (índice temporário); nunca `git add -A`, `reset --hard`, `stash`, `checkout`.
- **Testes em banco próprio:** `tests/phpunit-eproc.xml` (banco `oficialdata_test_eproc`), o mesmo da
  família eproc. Helper Pest é global — nome único.
- **Nunca migration nova.** HTML desconhecido nunca vira "nada consta". Casar por RÓTULO.
- **Worker carrega código na memória:** fonte nova exige `queue:restart` + PID conferido.

## Fora desta spec

Acervo antigo Apolo do TRF2 (consulta separada), TRF1/TRF3/TRF5 (PJe), militares.
