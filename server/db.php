<?php
// Conexão com o MySQL (o do XAMPP) + preparação automática do banco (schema, ajustes e dados iniciais).

const RAIZ = __DIR__ . '/..';

function configBanco(): array
{
    $env = [];
    if (is_file(RAIZ . '/.env')) {
        $linhas = @file(RAIZ . '/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (is_array($linhas)) {
            foreach ($linhas as $linha) {
                $linha = trim($linha);
                if ($linha === '' || $linha[0] === '#' || $linha[0] === ';') {
                    continue;
                }
                $pos = strpos($linha, '=');
                if ($pos === false) {
                    continue;
                }
                $chave = trim(substr($linha, 0, $pos));
                $valor = trim(substr($linha, $pos + 1));
                if (strlen($valor) >= 2 && (
                    ($valor[0] === '"' && $valor[strlen($valor) - 1] === '"') ||
                    ($valor[0] === "'" && $valor[strlen($valor) - 1] === "'")
                )) {
                    $valor = substr($valor, 1, -1);
                }
                if ($chave !== '') {
                    $env[$chave] = $valor;
                }
            }
        }
    }
    $pega = fn(string $k, string $padrao) => (isset($env[$k]) && $env[$k] !== '') ? trim((string) $env[$k]) : (getenv($k) ?: $padrao);
    $host = $pega('DB_HOST', '127.0.0.1');
    return [
        'host' => $host === 'localhost' ? '127.0.0.1' : $host,
        'port' => (int) $pega('DB_PORT', '3306'),
        'user' => $pega('DB_USER', 'root'),
        'password' => isset($env['DB_PASSWORD']) ? (string) $env['DB_PASSWORD'] : (string) (getenv('DB_PASSWORD') ?: ''),
        // o nome precisa ser igual ao do arquibooks.sql (no Linux o MySQL diferencia maiúsculas)
        'database' => $pega('DB_NAME', 'arquiBooks'),
    ];
}

class Db
{
    public PDO $pdo;
    private bool $mysql;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    }

    // SELECT -> lista de linhas (arrays associativos). INSERT/UPDATE/DELETE/DDL -> ['insertId' => ..., 'affectedRows' => ...].
    // Um parâmetro que seja array vira "?, ?, ?" (para usar com IN (?)).
    public function query(string $sql, array $params = []): array
    {
        [$sql, $params] = $this->expandir($sql, $params);
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        if ($st->columnCount() > 0) {
            return $st->fetchAll(PDO::FETCH_ASSOC);
        }
        return ['insertId' => (int) $this->pdo->lastInsertId(), 'affectedRows' => $st->rowCount()];
    }

    private function expandir(string $sql, array $params): array
    {
        $temLista = false;
        foreach ($params as $p) {
            if (is_array($p)) {
                $temLista = true;
            }
        }
        if (!$temLista) {
            return [$sql, array_values($params)];
        }
        $i = -1;
        $novos = [];
        $sql = preg_replace_callback('/\?/', function () use (&$i, $params, &$novos) {
            $i++;
            $p = $params[$i];
            if (is_array($p)) {
                foreach ($p as $x) {
                    $novos[] = $x;
                }
                return implode(', ', array_fill(0, count($p), '?'));
            }
            $novos[] = $p;
            return '?';
        }, $sql);
        return [$sql, $novos];
    }

    // Executa $fn($q) dentro de uma transação ($q = função que roda SQL como query()).
    public function tx(callable $fn)
    {
        $this->pdo->beginTransaction();
        try {
            $r = $fn(fn(string $sql, array $params = []) => $this->query($sql, $params));
            $this->pdo->commit();
            return $r;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    // Recria os dados básicos (perfis, escola, unidade, tipos de dívida) se tiverem sumido.
    public function garantirBase(): void
    {
        dadosBasicos($this);
    }

    // Refaz tabelas/colunas/dados básicos que faltarem (ex.: banco recriado com o site ligado).
    public function reparar(): void
    {
        prepararBanco($this);
    }
}

function conectarBanco(): Db
{
    $cfg = configBanco();
    $opcoes = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => true,
    ];
    $dsnBase = "mysql:host={$cfg['host']};port={$cfg['port']};charset=utf8mb4";

    // se o banco ainda não existir, cria (as tabelas vêm de database/arquibooks.sql, logo abaixo)
    $admin = new PDO($dsnBase, $cfg['user'], $cfg['password'], $opcoes);
    $admin->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '``', $cfg['database']) . '` CHARACTER SET utf8mb4');
    $admin = null;

    $pdo = new PDO($dsnBase . ';dbname=' . $cfg['database'], $cfg['user'], $cfg['password'], $opcoes);
    $pdo->exec("SET NAMES utf8mb4");
    return new Db($pdo);
}

// Roda prepararBanco() uma vez por vez que o servidor (php -S) é ligado.
// (o processo do php -S é o mesmo em todas as requisições; o PID identifica "esta vez que o servidor foi ligado")
function prepararUmaVez(Db $db): void
{
    $cfg = configBanco();
    $marca = sys_get_temp_dir() . '/arquibooks_' . md5(json_encode($cfg)) . '.pid';
    $pid = (string) getmypid();
    if (@file_get_contents($marca) === $pid) {
        return;
    }
    prepararBanco($db);
    @file_put_contents($marca, $pid);
}

function colunaExiste(Db $db, string $tabela, string $coluna): bool
{
    $r = $db->query(
        'SELECT COUNT(*) AS c FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?',
        [$tabela, $coluna]
    );
    return (int) $r[0]['c'] > 0;
}

function prepararBanco(Db $db): void
{
    // 1) cria as tabelas (a partir de database/arquibooks.sql) se ainda não existirem
    $existe = $db->query("SHOW TABLES LIKE 'tb_pessoa'");
    if (count($existe) === 0) {
        $sql = file_get_contents(RAIZ . '/database/arquibooks.sql');
        $sql = preg_replace('~/\*.*?\*/~s', '', $sql);
        foreach (explode(';', $sql) as $comando) {
            $comando = trim($comando);
            if ($comando === '' || preg_match('/^(drop|create)\s+database\b/i', $comando) || preg_match('/^use\b/i', $comando)) {
                continue;
            }
            $db->query($comando);
        }
        error_log('[ArquiBooks] Tabelas criadas a partir de database/arquibooks.sql');
    }

    // 2) colunas extras (bancos criados por versões anteriores do .sql podem não ter)
    if (!colunaExiste($db, 'tb_emprestimo', 'nr_renovacoes')) {
        $db->query('ALTER TABLE tb_emprestimo ADD COLUMN nr_renovacoes INT NOT NULL DEFAULT 0');
    }
    // tipo da pessoa (Aluno, Professor, Funcionário, Visitante). Quem já estava cadastrado continua como Aluno.
    if (!colunaExiste($db, 'tb_pessoa', 'nm_tipo')) {
        $db->query("ALTER TABLE tb_pessoa ADD COLUMN nm_tipo VARCHAR(15) NOT NULL DEFAULT 'Aluno'");
    }
    // nome do arquivo da capa do livro (a imagem fica em uploads/capas/); opcional
    if (!colunaExiste($db, 'tb_livro', 'nm_capa')) {
        $db->query('ALTER TABLE tb_livro ADD COLUMN nm_capa VARCHAR(100) NULL');
    }
    // gênero do livro (opcional; usado no filtro do Dashboard)
    if (!colunaExiste($db, 'tb_livro', 'nm_genero')) {
        $db->query('ALTER TABLE tb_livro ADD COLUMN nm_genero VARCHAR(50) NULL');
    }
    // marca ocorrências que a bibliotecária apagou do histórico de cobranças (o empréstimo em si continua)
    if (!colunaExiste($db, 'tb_emprestimo', 'fl_ocorrencia_oculta')) {
        $db->query('ALTER TABLE tb_emprestimo ADD COLUMN fl_ocorrencia_oculta TINYINT(1) NOT NULL DEFAULT 0');
    }

    // CPF não é mais usado: tira a coluna (e a tira da chave primária) de bancos criados antes. Os CPFs gravados são apagados.
    if (colunaExiste($db, 'tb_pessoa', 'cd_cpf')) {
        try {
            $db->query('ALTER TABLE tb_pessoa DROP PRIMARY KEY, ADD PRIMARY KEY (id_pessoa)');
            $db->query('ALTER TABLE tb_pessoa DROP COLUMN cd_cpf');
        } catch (Throwable $e) {
            error_log('[ArquiBooks] Não foi possível remover tb_pessoa.cd_cpf: ' . $e->getMessage());
            try {
                // plano B: a coluna fica, mas deixa de ser obrigatória
                $db->query("ALTER TABLE tb_pessoa MODIFY cd_cpf VARCHAR(11) NOT NULL DEFAULT ''");
            } catch (Throwable $e2) {
                error_log('[ArquiBooks] ' . $e2->getMessage());
            }
        }
    }

    // 2a) bancos antigos podem ter colunas pequenas demais (ou ENUM) para os status Avariado/Extraviado
    foreach ([
        ['tb_livro', 'nm_status_livro', 20, 'NOT NULL'],
        ['tb_livro', 'ds_status_livro', 255, 'NULL'],
        ['tb_emprestimo', 'ds_estado_livro', 255, 'NULL'],
    ] as [$tabela, $coluna, $tamanho, $nulo]) {
        try {
            $c = $db->query(
                'SELECT data_type AS tipo, character_maximum_length AS tam FROM information_schema.columns
                 WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?',
                [$tabela, $coluna]
            );
            if (!$c) {
                continue;
            }
            if (strtolower((string) $c[0]['tipo']) !== 'varchar' || (int) $c[0]['tam'] < $tamanho) {
                $db->query("ALTER TABLE $tabela MODIFY $coluna VARCHAR($tamanho) $nulo");
            }
        } catch (Throwable $e) {
            error_log("[ArquiBooks] Não foi possível ajustar $tabela.$coluna: " . $e->getMessage());
        }
    }

    // 2b) nomes antigos dos status de livro -> nomes novos (sem efeito se já migrado)
    $db->query("UPDATE tb_livro SET nm_status_livro = 'Avariado' WHERE nm_status_livro = 'Danificado'");
    $db->query("UPDATE tb_livro SET nm_status_livro = 'Extraviado' WHERE nm_status_livro = 'Perdido'");

    // 2c) perfil "Aluno" passa a se chamar "Pessoa" (só renomeia se "Pessoa" ainda não existir)
    if (!count($db->query("SELECT id_perfil FROM tb_perfil WHERE nm_perfil = 'Pessoa'"))) {
        $db->query("UPDATE tb_perfil SET nm_perfil = 'Pessoa' WHERE nm_perfil = 'Aluno'");
    }

    // 3) dados básicos (só insere o que estiver faltando)
    dadosBasicos($db);
}

// Perfis, escola, unidade e tipos de dívida. Só insere o que estiver faltando.
function dadosBasicos(Db $db): void
{
    $contar = fn(string $t) => (int) $db->query("SELECT COUNT(*) AS c FROM $t")[0]['c'];

    if ($contar('tb_permissao') === 0) {
        $db->query("INSERT INTO tb_permissao (nm_permissao) VALUES ('Administrador'), ('Consulta')");
    }
    $perms = $db->query('SELECT id_permissao, nm_permissao FROM tb_permissao');
    $idPerm = function (string $nome) use ($perms) {
        foreach ($perms as $p) {
            if ($p['nm_permissao'] === $nome) {
                return $p['id_permissao'];
            }
        }
        return $perms[0]['id_permissao'];
    };

    $perfis = array_column($db->query('SELECT nm_perfil FROM tb_perfil'), 'nm_perfil');
    foreach ([['Admin', 'Administrador'], ['Pessoa', 'Consulta']] as [$nome, $perm]) {
        if (!in_array($nome, $perfis, true)) {
            $db->query('INSERT INTO tb_perfil (nm_perfil, id_permissao) VALUES (?, ?)', [$nome, $idPerm($perm)]);
        }
    }

    if ($contar('tb_escola') === 0) {
        $db->query("INSERT INTO tb_escola (cd_escola, nm_escola) VALUES (1, 'Escola Padrão')");
    }
    if ($contar('tb_unidade') === 0) {
        $esc = $db->query('SELECT id_escola, cd_escola FROM tb_escola ORDER BY id_escola LIMIT 1')[0];
        $db->query("INSERT INTO tb_unidade (nm_unidade, id_escola, cd_escola) VALUES ('Unidade Principal', ?, ?)", [$esc['id_escola'], $esc['cd_escola']]);
    }

    // Valores das dívidas (editáveis direto na tabela): Atraso = valor POR DIA de atraso
    $tipos = array_column($db->query('SELECT nm_divida FROM tb_tipo_divida'), 'nm_divida');
    foreach (['Atraso', 'Dano', 'Perda'] as $nome) {
        if (!in_array($nome, $tipos, true)) {
            $db->query('INSERT INTO tb_tipo_divida (nm_divida, vl_divida) VALUES (?, ?)', [$nome, 0]);
        }
    }
    // Os valores são definidos pela pessoa responsável pela biblioteca. Versões antigas gravavam 1,00 / 20,00 / 50,00:
    // se ainda estão exatamente assim e nada foi cobrado até hoje, zera para o gerenciador definir.
    $atuais = $db->query('SELECT nm_divida, vl_divida FROM tb_tipo_divida');
    $v = function (string $n) use ($atuais) {
        foreach ($atuais as $t) {
            if ($t['nm_divida'] === $n) {
                return (float) $t['vl_divida'];
            }
        }
        return NAN;
    };
    $cobrados = (int) $db->query('SELECT COUNT(*) AS c FROM tb_emprestimo WHERE vl_total_devida IS NOT NULL AND vl_total_devida > 0')[0]['c'];
    if ($v('Atraso') == 1 && $v('Dano') == 20 && $v('Perda') == 50 && $cobrados === 0) {
        $db->query("UPDATE tb_tipo_divida SET vl_divida = 0 WHERE nm_divida IN ('Atraso', 'Dano', 'Perda')");
    }
}
