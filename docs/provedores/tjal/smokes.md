---
status: em-andamento
atualizado: 2026-11-01
owner: OficialData
tags: [provedor, evidencias, tjal]
---

# TJAL — provas e smokes

[Visão geral](README.md) · [Catálogo](catalogo-operacional.md)

## 2026-10-07 — organização, sem nova consulta

Foi verificada a presença das classes, providers e entradas comerciais. Não foi executada
consulta externa, emissão, protocolo ou débito. Essa verificação não é smoke do serviço.

As provas existentes permanecem nos contratos específicos deste diretório ou no ledger do
intermediário. Não há smoke positivo novo nesta reorganização; ausência de ledger próprio
não autoriza afirmar que o serviço nunca foi testado.

## Novas medições

Acrescentar, sem reescrever entradas anteriores: data, operação e escopo, referência de evidência
privada, resultado, custo de origem/solver e limitações. Nunca salvar segredo ou sessão aqui.

## 2026-11-01 — auditoria documental do kit CNPJ

CNPJ positivo e-SAJ 1º (564) e 2º (364 no controle alternativo).
Prova histórica em [e-SAJ direto](../../produtos/monitoramento-processos/esaj-direto.md),
seções da expansão de 02/09 e revalidação de 10/09. Contagens são das medições, não expectativa
atual. Consulta documental não prova cobertura criminal, identidade de cada registro ou
completude do tribunal; outros sistemas, sigilo e paginação mantêm limites próprios.
Sem consulta externa, gasto ou alteração de oferta nesta revisão. CPF fica para etapa posterior.

## 2026-11-01 — revisão contratual das três certidões SAJ PJ

[Contrato de 12/09](../../verticais/advocacia/certidoes-distribuicao-tjal.md) registra três
protocolos PJ e PDFs conferidos; classes/modelos do provider `saj_certidoes` revisados.
Limites: sem eproc/2º; criminal não inclui mera distribuição em andamento; cível não inclui
falência/recuperação e demais exclusões do documento. Testes compartilhados não ampliam
prova de natureza nem de acesso. Sem emissão, consulta ou custo novo; CPF adiado.

## 2026-11-01 — classificação documental PF do kit

Dois graus e-SAJ aceitam o filtro documental da família. Positivos CNPJ da auditoria anterior não comprovam descoberta CPF nem cobertura criminal. Positivo PF não localizado nos registros examinados; certidões SAJ têm naturezas e contratos independentes.

Referências: [e-SAJ direto](../../produtos/monitoramento-processos/esaj-direto.md) e classes `TjalEsajPrimeiroGrauFonte`/`TjalEsajSegundoGrauFonte`. Revisão local; nenhuma nova chamada/consulta/emissão ou gasto. Preset PF não foi habilitado.

## 2026-11-02 — revisão local de certidões PF, sem emissão

Três modelos SAJ de 1º grau, sem eproc/2º. Criminal exige também mãe e nascimento e tem objeto distinto de todos os processos criminais pendentes.

Contrato registra negativas PF dos três modelos em 12/09/2026. Não é positivo criminal ou prova de descoberta processual.

Referências: [contrato por modelo](../../verticais/advocacia/certidoes-distribuicao-tjal.md) e [ledger](smokes.md). Métodos de contrato/params e caminho efetivo inspecionados localmente; nenhum HTTP, CPF novo, protocolo, emissão, solver, gasto ou ativação. Provas citadas são históricas, não smokes novos.

## 2026-11-02 — positivo por CPF nos dois graus do e-SAJ

1º grau devolveu **10 autos** e o 2º grau **1 auto** (`0700824-12.2024.8.02.0044`), cada grau com
prova própria. `tjal_esaj_primeiro_grau` e `tjal_esaj_segundo_grau` passaram a atender CPF.

Método: parte PF de processo cível publicado no **DJEN do CNJ** (`comunicaapi.pje.jus.br`, campo
`destinatarios` com o número CNJ), nome raro escolhido à mão e resolvido em CPF pela nossa fonte
`busca_cpf_por_nome`. Classe criminal, família, infância e interdição ficaram fora do sorteio. CPF e
nome ficam na evidência privada `assets-privados/varredura-pf-20261102/`; aqui só o CNJ, que é
público. Autorização do Felipe em 02/11/2026, inclusive para o custo de captcha.

## 2026-11-22: prova das APIs de certidão por tribunal (OK do Felipe)

Emissão real no CNPJ da casa pelo `consulta:smoke-fonte --com-cadastro` (espelha o cadastro da Receita do lote), PDF conferido: CNPJ impresso e veredito no texto. Abre a API `/v1/consultas/certidao-...` correspondente (`config/api_tribunais.php`, chave `certidoes`).

Prova pelos pedidos reais de 21/11/2026 21:39 (CertidaoPedido 139, 140, 141; 2 etapas, baixados em ~5 min): cível, criminal e falência negativas, PDF com o CNPJ da casa ("NÃO CONSTAR distribuições"). Abrem `certidao-tjal-civel`, `-criminal` e `-falencia`.
