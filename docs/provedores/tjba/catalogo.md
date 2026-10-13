---
status: em-andamento
atualizado: 2026-10-05
owner: OficialData
tags: [provedor, tjba, catalogo]
---

# Catálogo TJBA

| Porta | Estado medido | Custo |
|---|---|---|
| Militância OAB | integrada à carteira: 15.598 atuações/3.841 CNJs BA60205; sistema/grau desconhecidos preservados; não fornece movimentos nem CPF/CNPJ | gratuita, sem captcha/proxy |
| Lista de certidão cível CNPJ 1º | ativa na consulta/vigilância: 24.412 CNJs INSS, polos ativo/passivo, PJE/SAIPRO/SAJPG; sem movimentos, CPF/terceiros/outros acervos fora deste recorte | origem gratuita; sem captcha/PDF/proxy |
| Lista recuperação/falência CNPJ 1º | ativa na consulta/vigilância; modelo 4 positivo Friggoms: 2 linhas/1 CNJ, também presente na lista cível; sem movimentos, carteira integral não comprovada | gratuita, sem captcha/PDF/proxy |
| Projudi 1º grau | integrado: CNPJ 5/5; OAB 575/575 em 21 páginas; nome 63 candidatos/3 páginas; número 112/112 eventos; pesquisa pública força ATIVO; CPF positivo pendente | Tencent: R$ 0,04/tarefa estimado; páginas adicionais sem novo captcha; sem proxy |
| eproc 1º grau | número/CNPJ/OAB/nome positivos; CPF apenas negativo | ativa; origem gratuita, 2Captcha US$ 0,0055/imagem medido; custo estimado R$ 0,04/tentativa |
| eproc 2º grau | não existe: Decreto 835/2025 art. 6º manda os recursos da competência delegada ao PJe do TRF1 | — |
| e-SAJ direto | timeout direto, 502 via ISP com controles positivos | sem captcha acionado |
| API oficial, filtro SAJPG/SAJSG | ativa como histórico; número/nome/OAB/detalhes positivos; CPF/CNPJ positivos pendentes | origem gratuita nas sondas, sem captcha/proxy |
| PJe 1º grau | número, CPF/CNPJ, OAB e nome **ativos** desde 2026-10-05 por partição de data de autuação (sem paginar); OAB pelo nome do advogado (Militância) com confirmação na ficha; inclui baixados | Tencent US$ 0,0074 ≈ R$ 0,04 por busca; descoberta até 25 buscas (~R$ 1); ficha sem captcha |
| PJe 2º grau | mesmo contrato do 1º grau, app_id próprio; CNPJ positivo 13 em 1 busca | idem |

Fontes `tjba_eproc_primeiro_grau`, `tjba_saj_primeiro_grau`, `tjba_saj_segundo_grau`,
`tjba_pje_primeiro_grau`, `tjba_pje_segundo_grau` e `tjba_projudi_primeiro_grau` ativas.
SAJ não é fonte de monitoramento/vigilância; eproc somente 1º grau, piloto restrito ao previdenciário delegado de Santo Antônio de Jesus.
PJe ativo nos dois graus por número, CPF/CNPJ, OAB e nome desde 2026-10-05: a página 2 da pesquisa
continua quebrada na origem, e a descoberta a evita dividindo a data de autuação.
Catálogo não define contrato: [README](sistemas.md), [ledger](smokes.md).
Estimativa antiga do motor R$ 0,015/tentativa não equivale ao custo USD medido; conciliação pendente.
