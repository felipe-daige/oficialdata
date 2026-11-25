---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [provedor, evidencias, cjf]
---

# CJF — provas e smokes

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

## 2026-11-01 — revisão documental CNPJ, sem nova emissão

Contrato e classes `CertidaoTrfDiretaFonteBase`/filhas conferidos. Provas de 27–29/09 no
[contrato](cjf-certidao-unificada.md) registram CNPJ cível parcial e resposta por região.
Emissão parcial não é negativa integral. Eleitoral recusa CNPJ; TRF6 não entra por inferência.
Caminho próprio é execução condicional da chave comercial, não cobertura adicional.
Sem consulta, emissão, solver ou custo novo. Disponibilidade atual e abrangência PJ
continuam sujeitas ao contrato por tipo/região e catálogo da conta.

## 2026-11-02 — revisão local de certidões PF, sem emissão

Cinco chaves para três modalidades, com caminhos alternativos. Resultado por região efetivamente emitida, sem incluir TRF6 pelo título unificada. Região ausente/ilegível fica indeterminada na direta, não negativa; complemento reutiliza pedido/PDF. Revisar normalizador legado da revenda antes de tratá-lo como equivalente.

Contrato registra cível/criminal/eleitoral PF, cinco regiões cada, lote784 em 28/09/2026. Prova histórica dos documentos não é descoberta processual nacional nem nova emissão nesta auditoria.

Referências: [contrato por região](cjf-certidao-unificada.md) e [ledger](smokes.md). Métodos de contrato/params e caminho efetivo inspecionados localmente; nenhum HTTP, CPF novo, protocolo, emissão, solver, gasto ou ativação. Provas citadas são históricas, não smokes novos.

## 2026-11-22: prova das APIs de certidão por tribunal (OK do Felipe)

Emissão real no CNPJ da casa pelo `consulta:smoke-fonte --com-cadastro` (espelha o cadastro da Receita do lote), PDF conferido: CNPJ impresso e veredito no texto. Abre a API `/v1/consultas/certidao-...` correspondente (`config/api_tribunais.php`, chave `certidoes`).

Etapa 1 protocolada em 22/11/2026 (entrega por e-mail, `--registrar-pedido --user=1`): cível (#145) e criminal (#146); o ingestor IMAP casa o PDF. A API abre quando o PDF chegar.

Atualização 22/11/2026 21:52: cível (#145) e criminal (#146) chegaram por e-mail em minutos, negativas, PDF com o CNPJ da casa; APIs abertas.

Atualização 22/11/2026 (CPF do dono): eleitoral protocolado (#148, entrega por e-mail).

Atualização 23/11/2026: eleitoral (#148, CPF do dono) chegou por e-mail, negativa, PDF com o CPF; API `certidao-justica-federal-eleitoral` aberta.
