# arquibooks

## Como iniciar (XAMPP + PHP, sem copiar nada para o htdocs)

O projeto pode ficar em **qualquer pasta** (Downloads, Área de Trabalho...). A API agora é em **PHP** e usa o `php.exe` do próprio XAMPP;
o site é entregue pelo servidor embutido do PHP (`php -S`), então **não precisa do Apache** nem do `htdocs`.

1. Abra o **XAMPP Control Panel** e ligue só o **MySQL** (Start).
2. Abra o **phpMyAdmin** (http://localhost/phpmyadmin) → **Importar** → escolha `database/arquibooks.sql` → **Importar**.
   (se o banco `arquiBooks` já existir, o arquivo apaga e recria; pule este passo para manter os dados atuais)
3. Dê dois cliques em **INICIAR.bat** (ou, no cmd, dentro da pasta do projeto:
   `C:\xampp\php\php.exe -S localhost:8000 -t dist server\router.php`). O navegador abre em http://localhost:8000.

- Na **primeira vez** o INICIAR.bat compila o site (`npm install` + `npm run build`, precisa do Node.js só nessa etapa) e cria a pasta `dist/`.
  Depois disso o Node não é mais usado. Se alterar algo em `src/`, rode `npm run build` de novo.
- Usuário/senha do MySQL: se for `root` sem senha (padrão do XAMPP) não precisa de nada. Senão, copie `.env.example` para `.env` e ajuste.
- Se o banco ou as tabelas não existirem, são criados sozinhos a partir de `database/arquibooks.sql`. Na primeira execução também são criados
  os dados básicos (perfis Admin/Pessoa, escola, unidade e os tipos de dívida sem valores prontos: a pessoa responsável define atraso, avaria e
  extravio em Devoluções → Ocorrências → Definir valor).
- **Acesso pronto para a apresentação:** o banco já vem com o usuário **admin@gmail.com** / senha **admin123** (veja "Dados iniciais" abaixo).
  Também dá para criar outro acesso em **Cadastre-se** na tela de login.
- Contas criadas pela versão antiga (Node) continuam entrando (precisa da extensão `sodium`, que já vem no PHP 8; se não entrar, use Cadastre-se de novo).
- Para desenvolver com recarga automática: deixe o `php -S localhost:8000 server\router.php` rodando e, em outro terminal, `npm run dev` (http://localhost:5173).

Arquivos da API (PHP): `server/router.php` (entrada do `php -S`), `server/api.php` (rotas e regras), `server/db.php` (conexão e preparo do banco),
`server/util.php` (datas, validações e as constantes `PRAZO_DIAS`, `MAX_RENOVACOES`, `ESPERA_DIAS`, `MAX_EMPRESTIMOS_ATIVOS`).

Regras: empréstimo de 15 dias; renovação (+15 dias, máx. 2) só na tela **Devoluções**; pessoa com livro atrasado fica
**Bloqueado**; máximo de 3 empréstimos ativos por pessoa. A turma da pessoa é **digitada** (não selecionada).
A tela de **E-mails Automáticos** não tem mais o Histórico de Envios (só o botão Enviar Agora).

### Dados iniciais (INSERTs) para a apresentação

No fim de `database/arquibooks.sql` há um bloco **"DADOS INICIAIS PARA A APRESENTAÇÃO"**. Ao importar o arquivo (passo 2) o banco já nasce com:

| O quê | Quanto | Detalhes |
| --- | --- | --- |
| Acesso ao site | 1 | **admin@gmail.com** / **admin123** (nome "admin"; a senha fica criptografada no banco) |
| Pessoas | 11 | 10 alunos (RM 10701 a 10710, turmas 1DS1, 1DS2, 2DS1, 2DS3, 3DS1, 3DS3) e 1 professor (P0001) |
| Livros | 20 | tombos 1001 a 1014 (literatura) e 2001 a 2006 (didáticos); 1 Avariado, 1 Extraviado, 5 Emprestados |
| Empréstimos | 13 | 5 em aberto (no prazo, vencendo, **1 atrasado** e 1 renovado) e 8 já devolvidos para o histórico/Dashboard |

- As datas dos empréstimos são relativas a **hoje** (`curdate()`), então a situação (no prazo, vencendo, atrasado) fica coerente no dia da apresentação.
- Os e-mails são fictícios (`@exemplo.com`) para o envio automático não escrever para ninguém de verdade.
- A pessoa do empréstimo atrasado (RM 10703) fica **Bloqueada**; para demonstrar um novo empréstimo use outro aluno (ex.: RM 10706) e um livro Disponível (ex.: tombo 1002).
- As multas continuam em R$ 0,00 (a pessoa responsável define em Devoluções → Ocorrências → Definir valor).
- Quer o banco vazio? Apague esse bloco do `.sql` antes de importar.
- **Atenção:** importar o `.sql` **apaga e recria** o banco `arquiBooks` (os dados atuais somem). Se já tem dados que quer guardar, baixe antes um backup em **Sistema → Backup**.

### Status do livro e livros que não voltam

- **Aba "Ocorrências"** (dentro de *Devoluções*): mostra o procedimento, os livros Avariados/Extraviados, o histórico de cobranças
  e o botão **Registrar ocorrência** (pessoa perdeu, livro roubado, devolvido avariado, ou livro do acervo avariado/não encontrado).
  O dashboard também mostra os totais de Avariados e Extraviados.

- **Status:** Disponível, Emprestado, **Avariado** e **Extraviado**. Em *Livros → Editar* a bibliotecária pode marcar um livro como
  Avariado/Extraviado (ex.: achado danificado ou não encontrado no inventário) — a observação com o motivo é obrigatória — e
  voltar para Disponível quando for consertado/encontrado. Livro Emprestado só muda pela devolução.
- **Previsão de devolução:** no cadastro do empréstimo vem sugerida com 15 dias, mas pode ser alterada (não pode ser anterior a hoje).
- **Livro avariado na devolução:** em *Devoluções → ✓ → Ocorrência = Livro avariado*: o livro fica Avariado (não pode ser emprestado)
  (sem valor fixo; só a multa de atraso, se houver, inclusive no extravio).
- **Pessoa perdeu ou teve o livro roubado:** em *Devoluções → ✓ → Ocorrência = Livro extraviado — perda/roubo*. O empréstimo é
  **encerrado** (a pessoa deixa de ficar bloqueada por atraso desse livro), o livro passa a **Extraviado** com o registro do que
  aconteceu (pessoa, data, motivo; no roubo, informe o nº do B.O. no campo de detalhes). Não há valor a pagar por avaria ou extravio.
- As multas (atraso por dia, avaria e extravio) começam em branco e são definidas pelo gerenciador da biblioteca em Ocorrências → Definir valor (tabela `tb_tipo_divida`). O sistema registra o valor, mas não controla o pagamento.

---

This template should help get you started developing with Vue 3 in Vite.

## Recommended IDE Setup

[VS Code](https://code.visualstudio.com/) + [Vue (Official)](https://marketplace.visualstudio.com/items?itemName=Vue.volar) (and disable Vetur).

## Recommended Browser Setup

- Chromium-based browsers (Chrome, Edge, Brave, etc.):
  - [Vue.js devtools](https://chromewebstore.google.com/detail/vuejs-devtools/nhdogjmejiglipccpnnnanhbledajbpd)
  - [Turn on Custom Object Formatter in Chrome DevTools](http://bit.ly/object-formatters)
- Firefox:
  - [Vue.js devtools](https://addons.mozilla.org/en-US/firefox/addon/vue-js-devtools/)
  - [Turn on Custom Object Formatter in Firefox DevTools](https://fxdx.dev/firefox-devtools-custom-object-formatters/)

## Customize configuration

See [Vite Configuration Reference](https://vite.dev/config/).

## Project Setup

```sh
npm install
```

### Compile and Hot-Reload for Development

```sh
npm run dev
```

### Compile and Minify for Production

```sh
npm run build
```

### Lint with [ESLint](https://eslint.org/)

```sh
npm run lint
```

### Backup dos dados (JSON)

- Menu **Sistema → Backup** (`/backup`): **Baixar backup agora** gera `arquibooks-backup-AAAA-MM-DD_HH-MM.json` com todas as tabelas
  (menos as sessões de login). **Restaurar backup** troca todos os dados atuais pelos do arquivo (pede para digitar RESTAURAR e,
  antes, baixa um backup dos dados de agora).
- Enquanto o sistema está aberto, uma cópia é guardada no navegador a cada 5 minutos. Se o servidor/banco cair, o botão baixa essa
  última cópia. Ela é apagada ao sair do sistema.
- O arquivo contém dados pessoais (nomes, e-mails) e as senhas já criptografadas: guarde em local seguro.
- Rotas: `GET /api/backup` e `POST /api/backup/restaurar` (em `server/api.php`; lista de tabelas em `TABELAS_BACKUP`).
- Depois de atualizar o projeto, rode `npm run build` de novo (ou apague a pasta `dist/` e abra o INICIAR.bat).

### Valores da multa e histórico

- Em *Devoluções → Ocorrências → Definir valores*, a pessoa responsável pela biblioteca define a **multa por dia de atraso**. O novo valor vale daí em diante; o que já foi cobrado não muda.
- *Devoluções → Histórico Geral de Empréstimos*: o botão da lixeira apaga um registro e **Apagar histórico** apaga todos os empréstimos
  já devolvidos (os em aberto ficam). Apagar o histórico de um empréstimo também o remove do histórico de ocorrências.
- *Ocorrências → Histórico de ocorrências*: a lixeira e **Apagar histórico** removem só da lista de ocorrências; o empréstimo
  continua no Histórico Geral. O status do livro (Avariado/Extraviado) não muda — para isso use **Disponibilizar novamente**.

### Regras do empréstimo

- **Prazo inicial:** 7 dias. **Renovação:** até 3 vezes, de 7 dias cada (empréstimo em atraso não renova).
- **Espera:** quem usou as 3 renovações de uma obra só pode retirá-la de novo 7 dias depois da devolução (vale para qualquer exemplar do mesmo título).
- Só livros **Disponíveis** podem ser emprestados; a devolução devolve o livro para Disponível.
- Os valores ficam em `server/util.php` (`PRAZO_DIAS`, `MAX_RENOVACOES`, `ESPERA_DIAS`, `MAX_EMPRESTIMOS_ATIVOS`).

- **RM opcional no empréstimo:** em *Empréstimos → Novo* dá para digitar o RM **ou** clicar na lupa e achar a pessoa pelo nome/turma
  (a lista também mostra o RM, preenchido ao clicar). A rota `POST/PUT /api/emprestimos` aceita `pessoaId` no lugar do `rm`.
- **Campo RM com consulta (`src/components/CampoRm.vue`):** em Empréstimos a lupa escolhe a pessoa; em Pessoas é só consulta e avisa se o RM digitado já existe.

### Capa dos livros (opcional)

- No cadastro/edição do livro há o campo **Capa do livro (opcional)** (JPG ou PNG, até 2 MB; a imagem é reduzida para 700 px antes de enviar).
- Na lista de livros, o ícone de **olho** abre a capa em tamanho grande (apagado quando o livro não tem capa).
- As imagens ficam na pasta `uploads/capas/` (o banco guarda só o nome do arquivo, coluna `tb_livro.nm_capa`, criada sozinha) e são entregues em `/capas/<arquivo>`.
  **Elas não vão dentro do backup .json**: copie a pasta `uploads/capas` junto com o backup.

### Filtros do Dashboard

- O painel de filtros fica sempre visível no Dashboard: **Tipo de pessoa**, **Turma**, **Período**, **Status do empréstimo**, **Autor** e **Livro / Gênero**. Dá para combinar vários e usar junto com o seletor de mês.
- Os filtros aparecem como etiquetas (✕ remove cada uma) e **✕ Limpar filtros** remove todos. Indicadores de empréstimos, gráficos e tabela mostram só o que combina com os filtros;
  **Autor** e **Gênero** também filtram os totais do acervo (total, disponíveis, avariados, extraviados).
- O PDF exportado mostra no cabeçalho quais filtros estavam ativos. API: `GET /api/dashboard?mes=AAAA-MM&tipo=&turma=&periodo=&status=&autor=&genero=`.
- **Gênero** é um campo novo e opcional no cadastro do livro (coluna `tb_livro.nm_genero`, criada sozinha).

### E-mails Automáticos (menu lateral)

- A página **E-mails Automáticos** mostra o histórico dos e-mails enviados automaticamente: quem recebeu, e-mail, livro, gatilho e quando foi enviado (mais recentes primeiro). Os gatilhos são **2 dias antes**, **no dia** e **2 dias depois** do vencimento (regra em `server/Services/NotificacaoEmprestimoService.php`).
- API: `GET /api/notificacoes-automaticas` (`server/Controllers/NotificacaoController.php`), lendo a tabela `tb_notificacao_emprestimo`. A lista fica vazia até que algum envio registre linhas nessa tabela.

### Backup: restaurar sem baixar de novo

- Ao restaurar, o sistema baixa por segurança os dados atuais. Se você baixou um backup na última hora, essa opção já vem desmarcada; dá para marcar/desmarcar manualmente.

### Tipos de pessoa (aluno, professor, funcionário, visitante)

- Em *Pessoas → Cadastrar Pessoa* escolha o **Tipo de pessoa**. **Aluno** usa RM + turma (digitada) + período. **Professor**, **Funcionário** e
  **Visitante** não têm turma: usam um **registro** (opcional — se ficar em branco o sistema gera P0001, F0001, V0001...). O e-mail
  continua obrigatório para todos. **O sistema não usa mais CPF** (a coluna é removida do banco na primeira execução; os CPFs antigos são apagados).
- O registro/RM é o que se digita em *Empréstimos → Novo*, então professor e visitante pegam livro do mesmo jeito que o aluno
  (mesmas regras: máx. 3 empréstimos, bloqueio por atraso, renovação só em Devoluções).
- Quem já estava cadastrado continua como Aluno (coluna `nm_tipo` em `tb_pessoa`, criada sozinha na primeira execução).

### Dashboard: seletor de mês

O seletor no topo do Dashboard (mês atual + 11 anteriores) chama `GET /api/dashboard?mes=AAAA-MM`. Sem o parâmetro, vale o mês atual;
mês futuro ou em formato errado devolve erro 400.

| Muda com o mês escolhido | Não muda (sempre a situação de hoje) |
| --- | --- |
| Devolvidos no Mês, gráfico por mês (6 meses até o escolhido), gráfico semanal (8 semanas até o fim do mês; a última semana pode incluir dias do mês seguinte), tabela de últimos empréstimos (até o fim do mês) e o PDF | Emprestados, Disponíveis, Total, Avariados e Extraviados (o banco guarda só o status atual de cada livro, sem histórico) |

Quando o mês escolhido não é o atual, a tela e o PDF mostram um aviso explicando isso. O status "Atrasado/Vencendo" da tabela também é calculado com a data de hoje.

### Exportar PDF (relatório do Dashboard)

O botão **Exportar PDF** do Dashboard abre a impressão do navegador; escolha **Salvar como PDF** como destino (o nome do arquivo já vem
sugerido como `ArquiBooks - Relatório do Dashboard - <mês> <ano>`). O relatório sai em A4 com:

1. **Cabeçalho:** logo, título, mês de referência, data/hora de emissão e quem emitiu.
2. **Seções numeradas (do mês escolhido no seletor):** 1. Indicadores do acervo · 2. Movimentação de empréstimos (gráficos) · 3. Últimos empréstimos (tabela).
3. **Rodapé** e numeração "Página X de Y" (a numeração depende do navegador; Chrome e Edge atuais suportam).

Menu lateral, barra de topo, botões e o campo de filtro **não** vão para o PDF. Se houver filtro aplicado na tabela, o PDF avisa qual foi.

Onde fica cada parte:

| Arquivo | Responsabilidade |
| --- | --- |
| `src/views/dashboard.vue` | Monta o cabeçalho/seções/rodapé do relatório e chama `exportarRelatorio()` |
| `src/utils/relatorioPdf.js` | Define o nome do arquivo e dispara a impressão (`exportarPdf`, `dataHoraBR`) |
| `src/assets/print.css` | Layout do papel: A4, margens, cores, quebras de página (tem índice no topo) |

Para criar o PDF de outra tela, use as classes de `print.css`: `.so-impressao` (aparece só no PDF), `.nao-imprimir` (some no PDF) e
`.evitar-quebra` (não deixa o bloco ser cortado entre páginas). O passo a passo está comentado no topo de `relatorioPdf.js`.

### Barra de busca e sino (topo das telas)

- **Busca:** digite 2+ letras de nome, RM/registro, e-mail, turma, tipo (ex.: "professor"), título, autor ou tombo. Aparecem pessoas, livros e
  empréstimos em aberto; clique (ou use as setas + Enter) para abrir a tela já filtrada. No celular a barra vira um ícone de lupa.
- **Sino:** avisos gerados na hora a partir dos dados — empréstimos **em atraso**, devoluções **próximas** (até 2 dias) e livros
  **avariados/extraviados**. O número vermelho conta os não lidos; clicar abre a tela com a pessoa filtrada. Atualiza a cada 1 minuto.
  (Não tem relação com os e-mails automáticos.)
