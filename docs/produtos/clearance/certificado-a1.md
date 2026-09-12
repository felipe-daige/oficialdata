---
status: concluido
atualizado: 2026-07-13
owner: Felipe
tags: [produtos, clearance, certificado-a1]
---

# Consulta SEFAZ com Certificado Digital A1 (Camada B — consumo)

> **Status:** 🔴 **O ENCODING ESTÁ ERRADO — medido em 2026-08-28 com certificado real.**
> A consulta assinada NUNCA funcionou; o fallback silencioso a fez parecer que sim.
>
> ⚠️ **Desde 2026-08-28 este encoding não é mais só do clearance.** O mesmo par
> `pkcs12_cert`/`pkcs12_pass` virou a credencial alternativa das **13 fontes de consulta** que hoje
> usam login GOV.BR (`App\Services\Consultas\Fontes\Concerns\CredencialGovBr::credencialOrigem`).
> Lá ele nasce **desligado** (`CONSULTAS_A1_ATIVO=false`) justamente porque o formato segue sem
> confirmação do fornecedor — o primeiro smoke com certificado real prova ou derruba os dois
> caminhos de uma vez.
> **Owner:** Felipe
> **Relacionado:** `docs/clearance/clearance-full-camada-a.md` (Camada A), `docs/clearance/cnpj-mascarado/README.md`

## O que faz

Quando o **cliente da nota** tem certificado A1 válido cadastrado, a consulta ao InfoSimples vai
**assinada** e a SEFAZ devolve o documento **completo**: tributos, itens com NCM/CFOP/CST, XML e a
**contraparte sem máscara**. Sem certificado, roda a consulta pública (comportamento de sempre).

**O gate é o próprio DADO, não uma flag:** tem cert válido → assinada; não tem → pública. A flag
`clearance.certificado.habilitado` (`CLEARANCE_CERTIFICADO_HABILITADO`, default `true`) é só
kill-switch.

## Contrato InfoSimples

Params do `receita-federal/nfe` (e `/cte`): **`nfe`** (ou `cte`) + **`pkcs12_cert`** + **`pkcs12_pass`**.
Fonte: doc pública https://infosimples.com/consultas/receita-federal-nfe/.

⚠️ **A doc pública lista os NOMES dos params mas NÃO o formato.** O `.pfx` é binário e a chamada é
form-urlencoded → mandamos **base64** (`base64_encode` do conteúdo do arquivo). É o único encoding
viável, mas **não está confirmado pelo fornecedor**.

⚠️ **Preço da consulta assinada é desconhecido** — a doc não informa se custa mais que os R$ 0,26 da
pública. Conferir no painel InfoSimples depois do 1º uso real (`header.price` também vai no log
`InfoSimples consulta`).

## Fluxo

```
DocumentoConsultaService::consultar(chave, tipo, clienteId)
  → CertificadoDigitalService::materialParaConsulta(clienteId)
       cert ativo + validade >= hoje + arquivo no storage?
         sim → ['pkcs12_cert' => base64(.pfx), 'pkcs12_pass' => Crypt::decryptString(senha)]
         não → null
  → InfoSimplesProvider::consultar(slug, [nfe|cte, +cert])
  → NfeSnapshotNormalizer: nfe_completa → consulta_sem_certificado (derivado do DADO)
```

**Rede de segurança:** se a consulta **assinada** for recusada (`erro_participante` = 608/619/620, ou
`fatal`), o serviço **reconsulta SEM o certificado** e loga
`"Clearance: consulta com certificado recusada"`. Motivo: o clearance básico é **pago** e não pode
regredir por causa de um formato de cert errado. **Se esse log aparecer, o contrato do `pkcs12_cert`
está errado** — é o sinal pra ajustar o encoding (ou falar com o InfoSimples).

## Segurança

O certificado A1 **e a senha em claro** são enviados ao InfoSimples **a cada consulta assinada**. É o
contrato que o provedor impõe (não há cofre/upload prévio nesta API). A senha sai do `Crypt` só no
momento do envio (`materialParaConsulta`). O `.pfx` fica cifrado em repouso? **Não** — o arquivo é
gravado cru no disk `local` (`storage/app/certificados/{cliente_id}/*.pfx`); só a **senha** é cifrada
(`Crypt::encryptString`). Endurecer o arquivo em repouso é dívida aberta.

## Como validar (obrigatório antes de confiar)

```bash
# 1. Cadastrar o A1 em /app/minha-empresa (seção Certificado Digital)
# 2. Smoke com o cliente dono do cert — 1 consulta paga, NÃO persiste nem cobra saldo:
docker exec oficialdata-app-1 php artisan clearance:smoke {chave} nfe --cliente={cliente_id}
```

O output diz na cara:
- `consulta_sem_certificado: NÃO (assinada)` + `nfe_completa: SIM` → **o cert pegou.**
- `consulta_sem_certificado: sim (pública)` → avisa que caiu no fallback. Ver o log
  (`docker logs oficialdata-app-1 | grep "certificado recusada"`) pra saber se foi recusa do
  provedor ou ausência de cert válido.

## Estado

- [x] Consumo do cert no `DocumentoConsultaService` (assinada quando há cert; pública quando não há).
- [x] `CertificadoDigitalService::materialParaConsulta` (validade + status + arquivo, base64 + senha).
- [x] Fallback defensivo pra consulta pública quando a assinada é recusada.
- [x] `clearance:smoke --cliente={id}` prova se o cert pegou.
- [x] Flag `clearance.certificado.habilitado` (kill-switch, default on).
- [x] Banner compartilhado nas telas `/app/clearance/*` quando o usuário ainda não possui certificado cadastrado, com atalho para `Minha Empresa`.
- [x] **Validação com certificado REAL — FEITA em 2026-08-28, e REPROVOU.** e-CNPJ A1 da
      F D D SERVICOS (ICP-Brasil/SERPRORFBv5, válido até 2027-08-24), senha conferida com
      `openssl pkcs12 -legacy`. A chamada assinada devolveu `604` **não faturado**:
      *"Não foi possível decriptar os parâmetros. Reveja sua integração."*
- [ ] 🔴 **Obter o contrato da CIFRA de parâmetros da InfoSimples** — não está na doc pública
      (conferido em `infosimples.com/consultas/*` e nas issues do GitHub deles). Está no painel
      autenticado ou com o suporte. É o único bloqueio: sem ele, nem o clearance nem as 13 fontes
      de consulta conseguem usar A1.
- [ ] Remover ou barulhar o **fallback silencioso** — ele transformou um contrato quebrado em
      "funciona" por 46 dias.
- [ ] Confirmar **preço** da consulta assinada no painel InfoSimples.
- [ ] Comparação Declarado × SEFAZ de **tributos** e **item-a-item** (o dado completo passa a chegar,
      mas as telas ainda não o comparam). Item-a-item no XML depende de `xml_notas_itens` (não existe).
- [ ] Cifrar o `.pfx` em repouso (hoje só a senha é cifrada).

## Log de progresso

- 2026-07-13 — Consumo do certificado implementado (`pkcs12_cert`/`pkcs12_pass` via base64), com
  fallback pra consulta pública em caso de recusa e smoke `--cliente`. Flag ligada em prod
  (`CLEARANCE_CERTIFICADO_HABILITADO=true`). Suíte clearance 128 verdes. **Sem cert real cadastrado,
  nada muda na prática** — a 1ª validação real é o passo que falta.
- 2026-07-13 — Banner de orientação adicionado às sete telas HTML de Clearance. O CTA abre diretamente
  a seção `Minha Empresa → Certificado Digital` e o banner desaparece quando há cadastro para o usuário.

- 2026-08-28 — O par `pkcs12_cert`/`pkcs12_pass` deixou de ser exclusivo do clearance: virou a
  credencial ALTERNATIVA das 13 fontes de consulta que usam login GOV.BR, dentro de
  `CredencialGovBr::credencialOrigem()` — ponto único, nenhuma subclasse tocada (era exatamente o
  desenho que o docblock da trait previa desde 2026-07). **Motivo:** o GOV.BR exige autorização
  MANUAL uma vez por portal e devolve `620` **faturado** até o titular autorizar (SEFAZ-MG,
  R$ 0,28, medido no lote 433; o MTE antes disso), e cada portal novo repete a dança — o
  certificado autentica direto. O GOV.BR **fica como fallback**, não é descartado: a InfoSimples
  aceita um dos dois pares. Config nova `consultas.certificado_a1` (`CONSULTAS_A1_ATIVO`,
  `CONSULTAS_A1_PFX`, `CONSULTAS_A1_SENHA`), **desligada por padrão** — o encoding continua sem
  prova, e ligar 13 fontes sobre uma suposição é o que este doc já avisava. 6 testes novos em
  `tests/Feature/Advocacia/CredencialA1SistemaTest.php`. ⚠️ O A1 de sistema resolve AUTENTICAÇÃO;
  onde a origem entrega dado do TITULAR do certificado (`receita_situacao_fiscal`, via e-CAC) o
  caminho continua sendo o A1 do próprio cliente, que é o desenho desta página.

- 2026-08-28 — 🔴 **O encoding foi PROVADO ERRADO com certificado real.** Um e-CNPJ A1 ICP-Brasil
  (F D D SERVICOS, SERPRORFBv5, emitido 2026-08-24) com a senha correta produziu `604` **não
  faturado**: *"Não foi possível decriptar os parâmetros. Reveja sua integração."* O `pkcs12_cert`
  **não é base64 puro do `.pfx`** — a InfoSimples exige a **cifra própria** que a §"Não custodiar
  senha GOV.BR" do README do provedor já mencionava, e cujo contrato não está na doc pública.
  **Consequência:** a consulta assinada nunca funcionou; o fallback defensivo ("reconsulta sem
  certificado") sempre teria disparado, e como não havia certificado cadastrado, ninguém viu. É o
  caso-escola do risco que este doc registrava desde julho — *"se esse log aparecer, o contrato do
  parâmetro está errado"* — sem que o log tivesse como aparecer.
  ⚠️ Achado colateral: **`openssl_pkcs12_read` do container NÃO abre certificados ICP-Brasil**
  (`error:0308010C ... unsupported`), porque o OpenSSL 3 bloqueia `RC2-40-CBC` sem o provider
  `legacy`. Como `CertificadoDigitalService::salvar()` valida por essa função, a tela de cadastro
  **recusaria todo A1 brasileiro alegando senha inválida**. Defeito independente do encoding.
