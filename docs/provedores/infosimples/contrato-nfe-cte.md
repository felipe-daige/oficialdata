---
status: concluido
atualizado: 2026-06-08
owner: OficialData
tags: [provedores, infosimples, clearance, nfe, cte]
---

# InfoSimples — NF-e Receita Federal (`receita-federal/nfe`)

Referência dos outputs reais da API InfoSimples para NF-e por chave de acesso.

Este arquivo existe para:
- mapear o payload bruto da InfoSimples
- registrar a taxonomia de códigos
- servir de apoio para os Code Nodes do n8n

Source of truth para persistência, wrappers e SQL de NF-e:
- [docs/n8n-clearance/nfe/clearance/](/var/www/html/docs/n8n-clearance/nfe/clearance/) — Code Nodes + query do clearance em lote
- [docs/n8n-clearance/nfe/busca-avulsa/](/var/www/html/docs/n8n-clearance/nfe/busca-avulsa/) — Code Nodes + query da busca avulsa

## Contexto atual (atualizado 2026-06-08)

- **OBSOLETO o que dizia esta seção antes** (persistência em `xml_notas` via n8n). O clearance foi
  **reimplementado 100% no Laravel** — ver `docs/superpowers/specs/2026-06-07-clearance-laravel-design.md`.
- Persistência: **`nfe_consultas` / `cte_consultas`** (UPSERT por `(user_id, chave_acesso)`), gravadas
  pelo `app/Services/Clearance/Sefaz/SnapshotPersister`. As tabelas **existem e estão em uso**.
- A consulta é feita pelo **Laravel** (`DocumentoConsultaService` → `InfoSimplesProvider`), não pelo n8n.
  **Param do InfoSimples = `nfe` / `cte`** (não `chave`/`chave_acesso`).
- Este documento segue útil só pelo **mapeamento lógico do payload** e pela **taxonomia de códigos** abaixo
  (os normalizers PHP foram portados dos Code Nodes em `docs/n8n/clearance-{nfe,cte}-lote/`).

## Grupos de resposta

| Grupo | Códigos | Tratamento canônico |
|---|---|---|
| Sucesso | `200` | Normalizar e persistir conforme a natureza da operação |
| Não encontrado | `612` | `NAO_ENCONTRADA`, sem retry |
| Indeterminado | `611` | `INDETERMINADO`, preservar `errors[]` |
| Erro de parâmetro | `608`, `619`, `620` | `ERRO_PARAMETRO`, sem retry |
| Retry temporário | `600`, `605`, `609`, `610`, `613`, `614`, `615`, `618` | Wait + retry 1x |

## Estado normalizado

| Estado | Origem |
|---|---|
| `AUTORIZADA` | `200` + situação/evento de autorização |
| `CANCELADA` | `200` + situação/evento de cancelamento |
| `DENEGADA` | `200` + situação/evento de denegação |
| `INUTILIZADA` | `200` + situação inutilizada |
| `NAO_ENCONTRADA` | `612` |
| `INDETERMINADO` | `611` |
| `ERRO_PARAMETRO` | `608`, `619`, `620` |
| `TIMEOUT` | retry esgotado |

## Mapeamento lógico do payload

| Campo InfoSimples | Campo lógico |
|---|---|
| `normalizado_chave_acesso` | `nfe_clearance.chave_acesso` |
| `nfe.situacao` | `nfe_clearance.situacao` / status derivado |
| `nfe.modelo` | `nfe_clearance.modelo` |
| `nfe.serie` | `nfe_clearance.serie` |
| `nfe.numero` | `nfe_clearance.numero` |
| `nfe.data_emissao` | `nfe_clearance.data_emissao` |
| `nfe.valor_total` / `totais.normalizado_valor_nfe` | `nfe_clearance.valor_total` |
| `nfe.emissao.natureza_operacao` | `nfe_clearance.natureza_operacao` |
| `nfe.emissao.tipo_operacao` | `nfe_clearance.tipo_operacao` |
| `emitente.*` | `nfe_clearance.emitente.*` |
| `destinatario.*` | `nfe_clearance.destinatario.*` |
| `nfe.eventos[]` | `nfe_clearance.eventos` |
| `produtos[]` | `nfe_clearance.produtos` |
| `totais` | `nfe_clearance.totais` |
| `url_xml`, `url_html`, `site_receipt` | `nfe_clearance.urls.*` |
| `xml_baixado_com_certificado` | `nfe_clearance.xml_completo` |
| `nfe_completa` | `nfe_clearance.nfe_completa` |
| `versao_xml` | `nfe_clearance.versao_xml` |

## Estrutura alvo do wrapper

```json
{
  "resultado_dados": {
    "nfe_clearance": {
      "status": "AUTORIZADA",
      "chave_acesso": "11111111111111111111111111111111111111111111",
      "tipo_documento": "NFE",
      "modelo": "55",
      "serie": "1",
      "numero": "111111",
      "data_emissao": "11/11/1111 11:11:11-11:11",
      "situacao": "AUTORIZADA",
      "situacao_ambiente": "produção",
      "valor_total": 808.72,
      "emitente": { "cnpj": "11111111111111", "nome": "...", "ie": "...", "uf": "SP", "municipio": "..." },
      "destinatario": { "cnpj": "", "cpf": "11111111111", "nome": "...", "uf": "SP", "municipio": "..." },
      "natureza_operacao": "...",
      "tipo_operacao": "1 - Saída",
      "eventos": [],
      "totais": {},
      "produtos": [],
      "urls": { "xml": null, "html": null, "site_receipt": null },
      "nfe_completa": false,
      "consulta_sem_certificado": true,
      "xml_completo": false,
      "versao_xml": "4.00"
    },
    "consultas_realizadas": ["nfe_clearance"],
    "infosimples_code": 200,
    "infosimples_code_message": "A requisição foi processada com sucesso.",
    "infosimples_billable": true,
    "infosimples_price": "0.24"
  }
}
```

## Observações

- A validação da chave de 44 dígitos continua no Laravel antes do envio ao n8n.
- `nfe.eventos[]` deve ser usado para detectar cancelamento mesmo quando `nfe.situacao` vier defasada.
- `site_receipt` é artefato temporário; pode ser persistido, mas não deve ser tratado como contrato estável.
- Regras de refund e SQL de NF-e ficam centralizadas em `docs/n8n-clearance/nfe/`.
