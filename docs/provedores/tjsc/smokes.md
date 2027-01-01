---
status: em-andamento
atualizado: 2027-01-01
owner: OficialData
tags: [provedor, evidencias, tjsc]
---

# TJSC — provas e smokes

[Visão geral](README.md) · [Catálogo](catalogo-operacional.md)

## 2026-10-07 — organização, sem nova consulta

Foi verificada a presença das classes, providers e entradas comerciais. Não foi executada
consulta externa, emissão, protocolo ou débito. Essa verificação não é smoke do serviço.

Ledgers existentes, preservados com as entradas originais:

- [eproc-smokes](eproc-smokes.md).

## Novas medições

Acrescentar, sem reescrever entradas anteriores: data, operação e escopo, referência de evidência
privada, resultado, custo de origem/solver e limitações. Nunca salvar segredo ou sessão aqui.

## 2026-11-02 — tentativa de homologar `certidao_tjsc`: a revenda não alcança a origem (R$ 0,00)

Autorizado por Felipe (teto de R$ 5,00 para a frente de certidões). Alvo **nosso**: CNPJ da casa,
PJ, 1º grau, cível — os defaults de `advocacia.tjsc.*`. Objetivo: provar a emissão e tirar
`certidao_tjsc` do limbo (a chave está precificada e no catálogo avulso, mas **fora** de
`advocacia.fontes_publicas_liberadas`, então `pronta()` devolve `false`).

**Três chamadas, três vezes `609`** — *"Tentativas de consultar o site ou aplicativo de origem
excedidas"*, `billable: false`, `price: "0.0"`, `errors: []`, `data_count: 0` e, decisivo,
**`site_receipts: []`**: a InfoSimples não chegou a abrir o portal. Tempos de parede 30 s, 6 s e
20 s; `elapsed_time_in_milliseconds` de 4.409 na segunda. API `2.2.40-20261030215625`, egresso
179.199.144.223.

🔴 **Nenhum pedido foi protocolado.** Sem `numero_pedido` não há órfão no tribunal e não há risco
de o retry legítimo virar `620` por duplicidade.

**A origem está no ar.** No mesmo minuto, `GET https://certidoes.tjsc.jus.br/` devolveu **200 em
0,14 s** com 83.035 bytes. A falha é do **provedor**, não do TJSC — é o que o `site_receipts`
vazio já dizia.

**Não é erro de parâmetro.** A doc pública de `tribunal/tjsc/pedido-certidao` lista exatamente os
campos que a nossa `TjscPedidoCertidaoFonte` envia (`instancia`, `tipo`, `finalidade_certidao`,
`nome`, `cpf`/`cnpj`, `rg`, `orgao_expedidor`, `uf`, `municipio`, `email`, `nome_mae`, `nome_pai`,
`birthdate`, `login_cpf`/`login_senha`, `pkcs12_cert`/`pkcs12_pass`) e confirma que **aceita CNPJ**.
Param errado daria `606`/`607`, que são billable; `609` é a origem inalcançável pelo provedor.

Custo de origem: **R$ 0,00** (609 não é billable nas três). Solver: R$ 0,00.

Limitações: isto **não homologa** a fonte e não a libera. O ciclo completo, quando a origem voltar,
custa R$ 0,26 da etapa 1 mais até 6 conferências de R$ 0,20 (`advocacia.tjsc.max_verificacoes` = 6,
backoff 6 h → 12 h → 24 h → 48 h), teto de **R$ 1,46** — o prazo declarado pelo tribunal é de até
5 dias úteis. Retentar é grátis enquanto o desfecho for `609`.

## 2026-11-01 — revisão local do pedido de certidão PJ

`TjscPedidoCertidaoFonte`, fluxo pedido/obtenção e teste correspondente conferidos.
Instância/tipo/requisitos e credencial são independentes da busca processual; prazo de
cinco dias úteis não é entrega imediata. Sem localizar nova prova externa nesta rodada;
testes simulados não comprovam emissão em todos os tipos/graus. Sem pedido, login, e-mail,
emissão ou gasto. Oferta/recomendação exige catálogo e prova da modalidade concreta.

## 2026-10-15 — Auditoria de sessão e intervenção

O comando existente */20 agora relata por tribunal ao mesmo vigia (silêncio em 35min), distinguindo falha técnica e sessão expirada. Jar e prazo declarados atuais preservados; ausência inicial de sessão não inscreve integração artificial. Nenhuma certidão ou processo novo consultado.

Infraestrutura e testes simulados na [matriz de sessões e intervenção](../origens.md#auditoria-de-sessões-e-intervenção--15102026). Evidência sanitizada em `assets-privados/auditoria-fontes-proprias-20261015/`. Custo novo de consulta/solver/custas: R$ 0; sem emissão, envio externo de teste ou alteração comercial. Observação de sinais não é homologação integral.


### Arquivo histórico dos artefatos — 15/10/2026

Material preservado integralmente, com SHA-256 conferido, fora da pasta de ativos. Os registros de execução anteriores permanecem intactos. Caminhos atuais:

- `assets-privados/auditoria-fontes-proprias-20261015` → `storage/app/arquivo-assets-20261015/historico-referencia/auditoria-fontes-proprias-20261015`.

## 2026-11-02 — revisão local de certidões PF, sem emissão

Pedido em duas etapas, grau/tipo por configuração; nascimento, RG e filiação são opcionais. Processamento pendente não é positivo; conferir 620 pelo texto antes de decidir se aguarda ou falha. Prova do eproc processual não homologa certidão.

Contrato registra pedido e desfecho pendente históricos; prova PF específica da emissão/entrega final por modalidade não localizada nesta revisão. Não fazer nova emissão para testar credencial.

Referências: `TjscPedidoCertidaoFonte`, [contrato de pedidos](../../verticais/advocacia/certidoes-govbr-eproc.md) e [ledger](smokes.md). Métodos de contrato/params e caminho efetivo inspecionados localmente; nenhum HTTP, CPF novo, protocolo, emissão, solver, gasto ou ativação. Provas citadas são históricas, não smokes novos.


## 2026-12-31

GET autenticado de `/pedidoCertidao` informado pelo responsável. O formulário mascarado confirma cível nos dois graus e pedido para outra pessoa, com confirmação de responsabilidade. A página exige veracidade sob as penas da lei e aceite da LGPD. Não aparece termo sobre robôs nessa página. [Campos e declarações](certidoes.md).

A implementação usou só a cópia mascarada, fora do repositório. Nenhum protocolo, download ou gasto nesta tarefa. Não foram medidos a resposta do POST, o retorno de municípios, o PDF, o prazo real, o custo nem o uso comercial. Testes simulados escritos, sem execução.

## 2027-01-01 — primeiros pedidos cíveis pelo caminho próprio (PJ, dois graus)

Autorização do Felipe para dois pedidos da própria empresa, com a conta gov.br dele. Um envio por grau, sem repetição. Não apareceu cobrança.

- **Aceitos:** 1º grau `8170745` e 2º grau `8170746`. HTTP 200, "pedido foi cadastrado com sucesso" e um número por página.
- **E-mail:** `no-reply@tjsc.jus.br` confirma o pedido no endereço informado e promete até 5 dias úteis, sem contar o dia do pedido. O do 2º grau avisou "certidão gerada" 12 segundos depois da confirmação. O do 1º grau ainda não tinha chegado na última leitura.
- 🔴 **O nosso leitor recusava o sucesso.** O logotipo da página traz uma aspa sobrando (`<img src="...png"" ...>`) e o `strip_tags` do PHP devolvia vazio. A resposta virava "ambígua". O texto agora sai por expressão regular. As duas respostas reais foram relidas com sucesso.
- **Download:** o e-mail aponta para `/download?numero=`. O formulário faz `GET /certidao/download` com `numero`, `cpfcnpj` e um **captcha de imagem** (`txtInfraCaptcha`), diferente do TJSP. `download_tjsc` segue vazio: PDF ainda não baixado nem lido.
- **Certidão do 2º grau vista (imagem, `8170746`):** negativa, gratuita, com nome, raiz do CNPJ e endereço da sede. Fórmula própria: "Certifica-se que […] NÃO CONSTAM processos CÍVEIS em tramitação, nesta instância". O leitor só conhecia as frases de SP e MS e a entregaria sem veredito. Corrigido sobre a transcrição. Falta conferir com os bytes do PDF.
- **Alcance impresso:** só processos em tramitação, com sigilo 0, 1 e 2. A certidão também sai negativa quando faltam dados para individualizar o processo. Os 90 dias são prazo de conferência da autenticidade, não validade. O rodapé traz o nome do titular da conta gov.br, com o CPF mascarado.
