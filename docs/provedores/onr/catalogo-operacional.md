---
status: em-andamento
atualizado: 2026-12-13
owner: OficialData
tags: [provedor, catalogo, onr]
---

# ONR — catálogo operacional

[Visão geral](README.md) · [Todas as origens](../origens.md)

Os [prazos por serviço](README.md#prazos-de-retorno-e-expediente--13122026) distinguem resposta
automática, acompanhamento em fila e emissão pelo cartório. Confira o prazo da cotação e o estado
do pedido antes de tratar a resposta da API como entrega.

**Estado vigente — 19/10/2026:** inteiro teor próprio funcionando de ponta a ponta no sistema
e na API, disponível para todos os usuários elegíveis de cada canal, incluindo José. Na API,
mantém-se a habilitação manual da conta; não há restrição de admin nem teto total do piloto.
Pedido, conferência e PDF usam `rpa_ridigital_certidao`, sem fallback automático à InfoSimples.
Prova real pedido107/lote989 e configuração em [Estado e limites](README.md#inteiro-teor-próprio-e2e-real-entregue--19102026).

Fotografia do registry e `CatalogoFontesAvulsas::grupos(PF/PJ)` em **07/10/2026**, sem usuário,
sem consulta à origem e sem cobrança. “Selecionável” não garante sucesso nem dispensa requisitos
do alvo, saldo, acordo, depósito ou cotação. `pronta()` sozinha não determina venda.
Preços, custo de captcha e reservas não são inferidos: autoridade em catálogo/config e contrato.

| Chave / implementação | Provider declarado | Natureza do caminho | `pronta()` | Selecionável PF / PJ | Caminho direto relacionado |
|---|---|---|---|---|---|
| [pesquisa_previa_bens](../../../app/Services/Consultas/Fontes/Advocacia/PesquisaPreviaBensFonte.php) | `rpa_onr` | Próprio | sim | sim / sim | — |
| [onr_mapa_registro](../../../app/Services/Consultas/Fontes/Advocacia/OnrMapaRegistroImoveisFonte.php) | `infosimples` | Terceiro | não | não / não | — |
| [registradores_matricula](../../../app/Services/Consultas/Fontes/Advocacia/RegistradoresMatriculaFonte.php) | `rpa_ridigital_vm` efetivo na emissão e conferência; declaração legada `infosimples` substituída pelo resolver | Próprio ativo | sim | sim / sim | `registradores_matricula_direta`: leitura e pedido homologados (#88/lote 915); protocolo ativo, sem fallback automático ([contrato](README.md)) |
| [registradores_certidao](../../../app/Services/Consultas/Fontes/Advocacia/RegistradoresCertidaoFonte.php) | `rpa_ridigital_certidao` efetivo na emissão e conferência; declaração legada `infosimples` substituída pelo resolver | Próprio ativo E2E | sim | sim / sim | `registradores_certidao_direta`: pedido, conferência e PDF ativos, pedido107/lote989 entregue; API aberta às contas habilitadas ([contrato](README.md)) |

Em breve, sem classe no registry (30/11/2026): `registradores_pesquisa_qualificada`, `registradores_certidao_onus`,
`registradores_certidao_vintenaria`, `registradores_certidao_transcricao`, `registradores_documento_arquivado`,
`registradores_monitor_registral`, `registradores_eprotocolo`, `pesquisa_previa_nacional`, `cnib_indisponibilidade` e as dez `registradores_certidao_*` de `EspecificacaoOnrCertidaoEmBreve` ([produtos-novos](produtos-novos.md)).

Log19/10/2026 — Catálogo alinhado à entrega real e à liberação geral; conferência local sem
emissão paga. Histórico de testes e prova no [ledger](smokes.md).

## Evidência e regras compartilhadas

**Nova integração com gate fechado — 17/10/2026:** mapa por localização público/autenticado,
com autorização informada pelo Felipe. Provider técnico implementado `onr_mapa`, separado de
`onr_mapa_registro` (InfoSimples/CAR). Oito schemas conferidos; 17 consultas gratuitas
amostrais de quatro camadas e competência. I1 e núcleo I2 testados localmente;
`ONR_MAPA_ATIVO=false`, sem rota/tela ou card comercial novo. Homologação por endereço e casos
independentes pendente; não atribuir `pronta()` ao provider técnico. Catálogo de 672 configurações
não é cobertura homologada. [Contrato](mapa-localizacao.md) ·
[Plano I1–I7](../../produtos/busca-matricula-localizacao.md#mapa-de-implementação--integração-nova-públicaautenticada) ·
[Provas e limites](smokes.md#2026-10-16--nova-integração-do-mapa-públicoautenticado-contratos-e-provas-gratuitas).

- [Resolver do caminho direto](../../../app/Services/Consultas/CaminhoDiretoResolver.php): a seleção pode depender de UF, município, alvo e sessão; ter par não significa fallback automático.
- [Resolver de providers](../../../app/Services/Consultas/ProviderResolver.php): execução concreta e envelope observado.
- [Catálogo comercial](../../../app/Services/Advocacia/CatalogoFontesAvulsas.php): seleção/preço/acordo; não copiar valores para outra autoridade.
- [Contrato comercial das fontes](../../plataforma/rpa/contrato-fonte-comercial.md): disponibilidade, autenticação, custo, duração e falhas.
- [InfoSimples — contrato](../infosimples/README.md) e [ledger](../infosimples/smokes.md): conferir slug, parâmetros e provas; não gastar para descobrir contrato.
