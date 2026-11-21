---
status: em-andamento
atualizado: 2026-11-02
owner: OficialData
tags: [provedor, origem, mpsp]
---

# MPSP — fontes e integrações

## Certidões PF no dossiê — revisão local de 02/11/2026

Dados: `CPF`, `nome`.

Duas certidões de procedimentos extrajudiciais, não carteira TJSP ou condenações. Natureza é o cabeçalho CAO Cível/CAOCRIM, pois o corpo tem a mesma frase de veredito. Não inventar nascimento/filiação nem usar falha histórica criminal como prova de indisponibilidade atual.

Prova revisada: Contrato implementado e exemplos de PF/PJ não discriminam por si uma prova PF completa por natureza/veredito. Localizar PDF e identidade específicos antes de ampliar homologação.

Referências: `CertidaoMpspCivelFonte`/`CertidaoMpspCriminalFonte` e [ledger](smokes.md). Inspeção local de parâmetros/chaves, com alvos sintéticos e HTTP bloqueado; não mede saúde externa nem libera PF no preset. Nenhuma emissão ou gasto novo.

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md)

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): chaves comerciais, execução, disponibilidade local e caminhos diretos.
- [Smokes](smokes.md): referência às provas existentes e regra para novas medições.

## Contrato e autoridade

**Dossiê PJ — revisão 01/11/2026:** cível e criminal são certidões distintas de procedimentos
extrajudiciais, provider `rpa_mpsp`. Natureza é conferida no cabeçalho CAO Cível/CAOCRIM, pois
a frase de veredito é igual nos dois. Nome e CNPJ compõem o alvo; não equivale a carteira do
TJSP ou a condenações. Criminal voltou após falha histórica de 09/09; comentário antigo que
diz não existir fonte publicada está superado pela filha registrada. Cadastro de inquéritos
por revenda é outro produto. Revisão no [ledger](smokes.md).

**Procedimentos por revenda:** `mp_sp_inquerito_civil` usa `mp/sp/inquerito-civil`, por
CPF/CNPJ, e espera `data[0].procedimentos[]`; não é processo judicial do TJSP nem a certidão
própria acima. A execução atual usa a página padrão 1, sem continuação automática comercial.
611 é indeterminado e 612 é vazio; ambos tiveram tarifa histórica R$ 0,24. Prova positiva CNPJ,
preço/política de paginação e disponibilidade seguem pendentes; não repetir tentativas pagas
sem controle indexado conhecido. Teste `MpSpInqueritoCivilFonteTest` protege o envelope e esses
desfechos; fixtures não homologam a origem. Complemento fica fora do preset processual.

Este diretório reúne a origem institucional. Cada integração tem contrato próprio; o catálogo
não substitui parâmetros, autenticação, escopo ou desfechos medidos. O provider da classe pode
ser revenda, caminho próprio ou serviço assistido. Confira as substituições por alvo antes de
concluir quem executa a consulta.

Providers declarados no registry: `infosimples`, `rpa_mpsp`.

Contrato específico consolidado ainda pendente: a implementação e as referências compartilhadas
estão no catálogo operacional. Nenhuma homologação foi inventada por esta organização.

## Próximos passos e manutenção

- [x] Origem, chaves e referências localizadas no inventário de 07/10/2026.
- [ ] Revalidar contrato e smoke da operação antes de ampliar ou alterar o conector.
- [ ] Consolidar eventuais parâmetros ainda dispersos na implementação, somente após medição.

## Log

- 2026-10-07 — Organização institucional baseada no registry e catálogo reais; sem consulta externa ou mudança de gates.
