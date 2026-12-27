<?php
// Utilitários e regras de negócio (datas sempre em "AAAA-MM-DD", sem depender de funções específicas do MySQL).

date_default_timezone_set('America/Sao_Paulo'); // o XAMPP vem com outro fuso; aqui vale o horário de Brasília

// Regras de negócio do empréstimo
const PRAZO_DIAS = 7; // prazo inicial e de cada renovação
const MAX_RENOVACOES = 3;
const ESPERA_DIAS = 7; // espera para pegar a mesma obra de novo, se atingiu o limite de renovações
const MAX_EMPRESTIMOS_ATIVOS = 3;

// Tipos de pessoa que podem pegar livros emprestados. Só o Aluno tem turma/período; os demais usam um "registro" (código).
const TIPOS_PESSOA = ['Aluno', 'Professor', 'Funcionário', 'Visitante'];
const PREFIXO_TIPO = ['Aluno' => 'A', 'Professor' => 'P', 'Funcionário' => 'F', 'Visitante' => 'V']; // código automático: P0001, F0001...

// Status de livro que a bibliotecária pode definir na tela de Livros ('Emprestado' só muda por empréstimo/devolução)
const STATUS_MANUAIS = ['Disponível', 'Avariado', 'Extraviado'];
const STATUS_COM_MOTIVO = ['Avariado', 'Extraviado'];

class HttpError extends Exception
{
    public int $status;

    public function __construct(int $status, string $mensagem)
    {
        parent::__construct($mensagem);
        $this->status = $status;
    }
}

function erro(int $status, string $msg): HttpError
{
    return new HttpError($status, $msg);
}

function hoje(): string
{
    return date('Y-m-d');
}

function agora(): string
{
    return date('Y-m-d H:i:s');
}

function dataUtc(string $iso): DateTimeImmutable
{
    return new DateTimeImmutable(substr($iso, 0, 10), new DateTimeZone('UTC'));
}

function addDias(string $iso, int $n): string
{
    return dataUtc($iso)->modify(($n >= 0 ? '+' : '') . $n . ' days')->format('Y-m-d');
}

// a - b, em dias
function diffDias(string $a, string $b): int
{
    return (int) round((dataUtc($a)->getTimestamp() - dataUtc($b)->getTimestamp()) / 86400);
}

// '2026-06-09' -> '09/06/2026'
function dataBR(string $iso): string
{
    return implode('/', array_reverse(explode('-', substr($iso, 0, 10))));
}

// 'atrasado' | 'vencendo' | 'no-prazo' | 'devolvido'
function statusEmprestimo($prevista, $devolucao): string
{
    if ($devolucao) {
        return 'devolvido';
    }
    $d = diffDias((string) $prevista, hoje());
    if ($d < 0) {
        return 'atrasado';
    }
    if ($d <= 2) {
        return 'vencendo';
    }
    return 'no-prazo';
}

// ---------- validações ----------
function txt($v): string
{
    if ($v === null || is_array($v)) {
        return '';
    }
    if (is_bool($v)) {
        return $v ? 'true' : 'false';
    }
    return preg_replace('/^\s+|\s+$/u', '', (string) $v) ?? '';
}

function soDigitos($v): string
{
    return preg_replace('/\D/', '', txt($v)) ?? '';
}

function emailOk(string $v): bool
{
    return (bool) preg_match('/^[^\s@]+@[^\s@]+\.[^\s@]+$/', $v);
}

function dataIsoValida(string $s): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) {
        return false;
    }
    $d = DateTime::createFromFormat('!Y-m-d', $s);
    return $d !== false && $d->format('Y-m-d') === $s;
}

function tam(string $s): int
{
    return mb_strlen($s, 'UTF-8');
}

// ---------- senha ----------
// Contas novas usam password_hash. Contas criadas pela versão antiga (Node) tinham "salt:hash" (scrypt);
// elas continuam funcionando se a extensão "sodium" do PHP estiver ligada (vem junto com o PHP 8).
function hashSenha(string $senha): string
{
    return password_hash($senha, PASSWORD_DEFAULT); // 60 caracteres (cabe no varchar(100))
}

function confereSenha(string $senha, string $guardado): bool
{
    if (str_starts_with($guardado, '$')) {
        return password_verify($senha, $guardado);
    }
    $partes = explode(':', $guardado);
    if (count($partes) !== 2 || $partes[0] === '' || $partes[1] === '') {
        return false;
    }
    if (!function_exists('sodium_crypto_pwhash_scryptsalsa208sha256_str_verify') || !defined('SODIUM_CRYPTO_PWHASH_SCRYPTSALSA208SHA256_SALTBYTES')) {
        return false;
    }
    try {
        // mesmos parâmetros do scrypt do Node: N=16384, r=8, p=1, salt = os 32 caracteres hexadecimais, 32 bytes de saída
        $calc = sodium_crypto_pwhash_scryptsalsa208sha256(
            32,
            $senha,
            $partes[0],
            SODIUM_CRYPTO_PWHASH_SCRYPTSALSA208SHA256_OPSLIMIT_INTERACTIVE,
            SODIUM_CRYPTO_PWHASH_SCRYPTSALSA208SHA256_MEMLIMIT_INTERACTIVE
        );
        return hash_equals($partes[1], bin2hex($calc));
    } catch (Throwable $e) {
        return false;
    }
}
