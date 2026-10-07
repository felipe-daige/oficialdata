---
status: em-andamento
atualizado: 2026-09-16
owner: OficialData
tags: [advocacia, certidoes, tjal, saj, caminho-proprio, al]
---

> **Organização judicial (07/10/2026):** retomar pela [memória por tribunal](../../provedores/tribunais/tjal.md). Este documento mantém o contexto do produto; disponibilidade e entrega exigem código/config e ledger atuais.

# Certidões de distribuição do TJAL — as primeiras que nascem sem revenda

> **Estado:** 3 fontes construídas, registradas e **em janela de admin**. Os 3 pedidos reais foram
> protocolados em 2026-09-12 e o tribunal ainda não emitiu — ver §4.

## 1. O que muda em relação ao TJSP e ao TJMS

Aquelas duas famílias nasceram **substituindo** uma revenda InfoSimples. O TJAL não tem o que
substituir: **não existe slug `tribunal/tjal/*` no catálogo da InfoSimples** (conferido em
2026-09-12). Consequências de desenho, todas verificadas em teste:

- as chaves **não** entram em `CaminhoDiretoResolver::CAMINHOS_DIRETOS` — não há par vendida×direta;
- elas **são** a chave vendida, e se precificam sozinhas (`custoCreditos()` lê `consultas.fontes.*`);
- o nome não leva sufixo `_direta`, porque não são o caminho de nada.

É venda nova, não troca de custo.

## 2. As 3 fontes

| Chave | Modelo no portal | Classe |
|---|---|---|
| `certidao_tjal_civel` | `38` CÍVEL | `TjalCivelFonte` |
| `certidao_tjal_criminal` | `39` CRIMINAL | `TjalCriminalFonte` |
| `certidao_tjal_falencia` | `40` FALÊNCIA, INSOLVÊNCIA, REC. JUDICIAL/EXTRAJUDICIAL E CONCORDATA | `TjalFalenciaFonte` |

🔴 **Os códigos são do TJAL e não têm relação com os do TJSP** (58/54/52/6/94). Traduzir de um
tribunal para o outro pediria a certidão errada. Travado por teste.

O portal oferece mais dois modelos, deixados fora deste corte por decisão de produto:
**`41` EXECUÇÃO FISCAL** e **`52` MILITAR** — nenhum tem equivalente no TJSP.

## 3. O que a medição de 2026-09-12 estabeleceu (GET grátis, R$ 0)

- O host é **`www2.tjal.jus.br`**, não `esaj.tjal.jus.br` — o mesmo que o `EsajProvider` já usa na
  pesquisa processual. `esaj.tjal.jus.br` não resolve.
- `abrirCadastro.do` (82 KB) e `abrirDownload.do` (29 KB) respondem `200` e declaram **os mesmos 32
  campos** do formulário do TJSP, mais `entity.nuRgDig` (dígito do RG).
- **reCAPTCHA v3 só no pedido**, com chave própria; **nada** na conferência. Economia idêntica à do
  TJSP: ~R$ 0,01 de CapSolver na etapa 1, R$ 0,00 na etapa 2.
- 🔴 **Não existe `_csrf` em página nenhuma.** Era a única diferença de protocolo, e fazia o
  tribunal inteiro morrer em `retry` antes da primeira requisição. O `SajCertidoesProvider` passou
  a tratar o token como opcional (`cabecalhosAjax()`), e quem monta o corpo continua sendo o
  formulário — sem o campo declarado, o par nem chega a existir.
- ⚠️ `consultarCamposPorModeloSelecionado.do` **existe no servidor mas a página não o chama**, e
  chamá-lo à mão devolve `[null]` nos três modelos. Por isso `camposPfDoModelo()` fica vazio: a
  obrigatoriedade por modelo sai do primeiro envio real, não de suposição.
- Nenhuma menção a custas no formulário — mas o TJAL também **não** imprime "sem custas" como o
  TJSP. Só o primeiro pedido real resolve.

## 4. Os 3 protocolos reais (2026-09-12)

| Pedido | Modelo | Nº no TJAL | `CertidaoPedido` | Estado |
|---|---|---|---|---|
| cível | 38 | **4944163** | #35 | ✅ `baixada` |
| criminal | 39 | **4944164** | #36 | ✅ `baixada` |
| falência | 40 | **4944165** | #37 | ✅ `baixada` |

Alvo: `63112970000107` (F. D. D. SERVICOS LTDA), PJ. Etapa 1 aceita nas três (`200`, R$ 0,01 de
captcha cada), **PDF com fé pública entregue no mesmo dia** e arquivado. As três voltaram
**NEGATIVAS**, com validade de **30 dias** declarada no próprio documento.

⚠️ O tribunal **não declara prazo** na tela (`prazoDeclaradoDias()` segue `null`): emitiu no mesmo
dia nos três, mas prometer isso ao cliente seria inventar SLA de terceiro.

🟢 **Sem custas.** Nenhuma menção a recolhimento no formulário nem no PDF, e nada foi cobrado.

### O que o PDF obrigou a mudar no motor

O TJAL escreve as mesmas coisas com outras palavras, e cada uma delas **silenciava um campo**:

| Campo | TJSP / TJMS | TJAL | Efeito antes do conserto |
|---|---|---|---|
| veredito | `verificou/verifiquei NADA CONSTAR` | **`verifiquei NÃO CONSTAR`** | certidão NEGATIVA voltava sem veredito |
| validade | `com validade de 30 dias` | **`sua validade É de 30 dias`** | certidão de 30 dias entrava no acervo sem vencimento |
| fecho | `São Paulo, 10 de setembro de 2026.` | **`… de 2026 às 09h56min.`** | sem data de emissão |
| registros | `…, anteriores a DD/MM/AAAA` | **`…, anteriores,`** (sem data) | campo nulo |

🔴 **E um que nenhuma grafia resolveria:** no TJAL o `registros()` é **idêntico nos três modelos**
("feitos do Estado de Alagoas"). Só a frase *"a pesquisa acima refere-se a …"* separa cível de
criminal de falência. Por isso o parser ganhou `refereSe()` e a conferência de natureza passou a
aceitar **as duas** frases — sem isso, pedir cível e receber criminal passaria despercebido, que é
justamente o que essa conferência existe para impedir. De quebra, o recado de divergência nomeava
"O TJSP" em qualquer tribunal; agora usa a sigla certa.

### 🔴 Duas ressalvas de PRODUTO que o PDF impõe

1. **A certidão não contempla o Sistema Eproc nem o 2º grau** — está escrito no documento. É a
   mesma divisão do TJSP, e ignorá-la foi o que custou 6 semanas de vitrine lá. Está nas
   especificidades dos três cards.
2. **A criminal do TJAL é mais ESTREITA que a do TJSP.** Ela cobre *"AÇÕES CRIMINAIS com condenação
   transitada em julgado ou EXECUÇÕES PENAIS"* — processo criminal em andamento **não aparece**.
   Não equivale a uma certidão de distribuição criminal, e o card diz isso.

E a cível exclui, por escrito, execução fiscal, insolvência, falência, recuperação e concordata —
o que faz da `certidao_tjal_falencia` complemento obrigatório, não alternativa.

## 5. Pessoa física — medida e liberada na cível

O TJAL exige de PF **quatro** campos que o TJSP não pede, e o rito de descoberta custou R$ 0,03 em
captcha e **nenhum ato jurídico**: cada envio incompleto é *recusado na validação*, e o próprio
tribunal lista o que falta.

| Tentativa | Resposta do TJAL | O que ensinou |
|---|---|---|
| forma mínima do TJSP | *"O campo RG… Gênero… **Nacionalidade**… **Estado Civil** deve ser preenchido"* | 2 campos novos, inexistentes no nosso alvo |
| com nacionalidade em TEXTO | *"O campo Nacionalidade deve ser preenchido"* | o widget guarda **código**, não texto |
| com o par código+texto | ✅ pedido **4944186** | `1` = brasileira |
| criminal, forma mínima | *"O campo Nome da mãe… Data de nascimento…"* | a criminal tem forma **completa**, como o modelo 6 do TJSP |
| criminal, forma completa | ✅ pedido **4944344** | contrato fechado |

**A certidão de PF na mão (004944186) é o que prova os códigos**, e nenhum buscador nos deu:
imprime *"FELIPE DEVECCHI DAIGE, **brasileira**, **solteiro**, vinculado ao RG: 2410267, CPF:
084.036.521-78"*. O eco da origem é a única evidência aceitável para um código que o
`jsp/search/searchNacionalidade.jsp` só entrega com sessão.

🔴 **Nacionalidade e estado civil não vêm de fonte nenhuma** — são fatos civis que só o cliente
informa. Por isso entraram como **select** no formulário (`public/js/campos-consulta.js`), não como
texto livre: o portal casa por CÓDIGO, e "brasileiro(a)" ou "Brasil" não casariam na tabela,
recusando o alvo sem o usuário entender. Nacionalidade tem **uma** opção porque é a única com
código provado; rótulo fora da tabela devolve `''` e o alvo é recusado **antes de cobrar**, nunca
protocolado com dado errado sobre alguém. As tabelas são por tribunal (`codigosEstadoCivil()`,
`codigosNacionalidade()`): no TJSP há 11 estados civis com dois "Solteiro", no TJAL há 8 e o `8` é
"União Estável".

### Estado da liberação (2026-09-12)

**As 6 certidões saíram no mesmo dia**, todas NEGATIVAS, validade de 30 dias, lidas pelo
`CertidaoSajPdf` sem ajuste:

| Chave | Janela de admin | PJ | PF |
|---|---|---|---|
| `certidao_tjal_civel` | ✅ aberta | ✅ 4944163 | ✅ 4944186 |
| `certidao_tjal_criminal` | ✅ aberta | ✅ 4944164 | ✅ 4944344 |
| `certidao_tjal_falencia` | ✅ aberta | ✅ 4944165 | ✅ 4944340 |

Os dois ramos vendem nas três.

## 5.1 Rótulos dos chips encurtados (2026-09-16)

Três rótulos passavam de 20 caracteres e deixavam `CoberturaChipsVitrineTest` vermelho desde
2026-09-12. Acima desse limite o rodapé do card corta com reticências, e rótulo cortado informa
menos que nada. **Só o rótulo mudou — o texto do chip está intacto:**

| Antes | Agora | Por quê |
|---|---|---|
| Não cobre o eproc nem o 2º grau | **Sem eproc e 2º grau** | mesma promessa, 19 caracteres |
| Condenação transitada em julgado | **Só condenação final** | mesma grafia da criminal do TJDFT, que tem a mesma regra |
| Só AL, falência e recuperação | **Complementa a cível** | é como o próprio texto do chip já descreve a certidão ("o complemento obrigatório da certidão cível"), e diz ao comprador o que ele precisa saber: sozinha ela é metade |

## 6. O que ainda falta

1. ~~Colher os 2 PDFs de PF pendentes~~ ✅ feito — PF liberado nas três.
2. ~~PF estrangeira~~ ✅ **191 de 195 nacionalidades ligadas** (2026-09-12). A tabela veio do
   próprio servidor: a lupa do campo chama `/sco/AjaxServlet.ajax?tagId=nacionalidade&property=
   deNacionalidade&value=…` com a sessão da página, e devolve XML `<r n="…cdNacionalidade" v="11"/>`.
   Só entrou o par cujo nome voltou IDÊNTICO ao pedido. Os códigos não seguem a ordem alfabética
   (Brasileira = 1, Argentino = 11, Português = 146), então nada foi deduzido. Mora em
   `App\Services\Consultas\SajCertidoes\NacionalidadesTjal`.

   **Aceitação no envio provada sem protocolar:** modelo 41 (nunca pedido), RG e estado civil em
   branco de propósito, nacionalidade `11`. A recusa citou só os dois campos vazios — a
   nacionalidade estrangeira passou. (No modelo 38 a mesma sonda bateu antes no guarda de
   duplicidade do tribunal: *"já existe outra solicitação com os mesmos dados. Aguarde 10 dias"*.)

   ⚠️ **Faltam 4: Americano, Equatoriano, Russo, Turco.** A busca do portal é por TRECHO e cada um
   tem um primo que o contém (Norte-Americano, Guiné-Equatoriano, Bielorrusso, Turcomano) —
   o servidor responde *"Mais de um registro encontrado"*, inclusive buscando por código (o
   `LIKE` pega 151, 1151…). Só a grade da lupa os separa. Estão FORA do select de propósito, e
   alvo com essas nacionalidades é recusado antes de cobrar.
3. **O 2º grau do TJAL**, que estas certidões declaram não cobrir: produto à parte, e hoje não
   existe nem aqui nem na revenda.

## 7. Nota de segurança que saiu daqui

`advocacia.fontes_janela_admin` era lida **só** da env: fonte nova só nascia gateada se alguém
lembrasse de editar o `.env` do servidor, e esquecer publicava a fonte para todo mundo no deploy.
Passou a ser **aditiva** (lista fixa no código + env), como `fontes_publicas_liberadas` sempre foi.
A env continua podendo fechar a janela de qualquer chave sem deploy.
