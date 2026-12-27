drop database if exists arquiBooks;
Create database arquiBooks character set utf8mb4;
/*drop database arquibooks;
SHOW TABLES FROM arquibooks;*/
Use arquiBooks;

Create table tb_escola
(
	id_escola int not null auto_increment,
    cd_escola int not null unique,
    nm_escola varchar(150) not null,
    Constraint tb_escola
		primary key(id_escola, cd_escola)
);

create table tb_permissao
(
	id_permissao int not null auto_increment unique,
    nm_permissao varchar(20) not null,
    constraint tb_permissao
		primary key(id_permissao)
);

create table tb_perfil
(
	id_perfil int not null auto_increment unique,
    nm_perfil varchar(10) not null,
    id_permissao int,
	constraint tb_perfil
		primary key(id_perfil),
	constraint fk_tb_perfil_tb_permissao
		foreign key(id_permissao)
			references tb_permissao(id_permissao)
);



Create table tb_unidade
(
	id_unidade int not null auto_increment,
	nm_unidade varchar(150) not null,
    id_escola int,
    cd_escola int,
	Constraint tb_unidade
		primary key(id_unidade),
	Constraint fk_tb_unidade_tb_escola
		foreign key(id_escola, cd_escola)
			references tb_escola(id_escola, cd_escola)
);

Create table tb_curso
(
	id_curso int not null auto_increment,
    nm_curso varchar(30),
    nm_modulo varchar(10),
    nm_periodo varchar(10),
    constraint tb_curso
		primary key(id_curso)
);

Create table tb_pessoa
(
	id_pessoa int not null auto_increment unique,
    nm_pessoa varchar(150) not null,
    nm_email varchar(150) not null,
    id_geral varchar(10),
    nm_tipo varchar(15) not null default 'Aluno',
    id_perfil int,
    id_unidade int,
    id_curso int,
    constraint tb_pessoa
		primary key(id_pessoa),
	constraint fk_tb_pessoa_tb_perfil
		foreign key(id_perfil)
			references tb_perfil(id_perfil),
	constraint fk_tb_pessoa_tb_unidade
		foreign key(id_unidade)
			references tb_unidade(id_unidade),
	constraint fk_tb_pessoa_tb_curso
		foreign key(id_curso)
			references tb_curso(id_curso)
);

Create table tb_usuario(
	id_usuario int auto_increment not null unique,
    nm_login varchar(100) not null,
    cd_password varchar(100) not null,
    id_pessoa int,
    dt_criacacao_usuario timestamp null default null,
    dt_acesso timestamp null default null,
    Constraint tb_usuario
		primary key(id_usuario),
	Constraint fk_tb_usuario_tb_pessoa
		foreign key(id_pessoa)
			references tb_pessoa(id_pessoa)
);

create table tb_token (
	id_token int auto_increment not null,
    cd_token varchar(255) not null,
    id_usuario int,
    constraint tb_token
		primary key(id_token),
	constraint fk_tb_token_tb_usuario
		foreign key(id_usuario)
			references tb_usuario(id_usuario)
);


Create table tb_autor
(
	id_autor INT auto_increment not null,
    nm_autor varchar(100) not null,
    Constraint tb_autor
		primary key(id_autor)
);

Create table tb_livro 
(
	id_livro int auto_increment not null,
	cd_tombo int not null unique,
	nm_livro varchar(100) not null,
	dt_livro_adquirido date not null,
    nm_status_livro varchar(20) not null,
    ds_status_livro varchar(255),
    nm_capa varchar(100),
    nm_genero varchar(50),
    id_autor INT,
	Constraint tb_livro 
		primary key(id_livro),
	Constraint fk_tb_livro_tb_autor
		foreign key(id_autor)
			references tb_autor(id_autor)
);
Create table tb_tipo_divida(
	id_tipo_divida int auto_increment not null,
    nm_divida varchar(100),
    vl_divida numeric(15,2),
    constraint tb_tipo_divida
		primary key(id_tipo_divida)
);


Create table tb_emprestimo
(
	id_emprestimo INT auto_increment not null,
    dt_emprestimo timestamp not null default current_timestamp,
	dt_devolucao_prevista date not null,
    dt_devolucao date,
    ds_estado_livro varchar(255),
    vl_total_devida numeric(15,2),
    id_tipo_divida int,
    id_pessoa INT,
    id_livro int,
    nr_renovacoes int not null default 0,
    fl_ocorrencia_oculta tinyint(1) not null default 0,
    Constraint tb_emprestimo
		primary key(id_emprestimo),
    Constraint fk_tb_emprestimo_tb_pessoa
		Foreign key(id_pessoa)
			References tb_pessoa(id_pessoa),
    Constraint fk_tb_emprestimo_tb_livro
		Foreign key(id_livro)
			References tb_livro(id_livro),
	Constraint fk_tb_emprestimo_tb_tipo_divida
		foreign key(id_tipo_divida)
			references tb_tipo_divida(id_tipo_divida)
);

create table tb_notificacao_emprestimo
(
	id_notificacao_emprestimo int auto_increment not null,
    dt_notificacao_emprestimo timestamp not null default current_timestamp,
    id_emprestimo int,
    constraint tb_notificacao_emprestimo
		primary key(id_notificacao_emprestimo),
	constraint fk_tb_notificacao_emprestimo_tb_emprestimo
		foreign key(id_emprestimo)
			references tb_emprestimo(id_emprestimo)
);

/* =====================================================================
   DADOS INICIAIS PARA A APRESENTAÇÃO (INSERTs)
   Ao importar este arquivo o banco já nasce com: acesso admin, pessoas,
   livros e alguns empréstimos. As datas dos empréstimos são relativas
   a HOJE (CURDATE), então sempre aparecem coerentes (no prazo, vencendo,
   atrasado). Para começar com o banco vazio, apague este bloco inteiro.
   ===================================================================== */

/* ---- dados básicos (o sistema precisa deles) ---- */
insert into tb_permissao (nm_permissao) values ('Administrador'), ('Consulta');

insert into tb_perfil (nm_perfil, id_permissao) values
('Admin',  (select id_permissao from tb_permissao where nm_permissao = 'Administrador')),
('Pessoa', (select id_permissao from tb_permissao where nm_permissao = 'Consulta'));

insert into tb_escola (cd_escola, nm_escola) values (1, 'ETEC Doutora Ruth Cardoso');

insert into tb_unidade (nm_unidade, id_escola, cd_escola)
values ('Unidade Principal', (select id_escola from tb_escola where cd_escola = 1), 1);

/* multas começam em 0: a pessoa responsável define em Devoluções > Ocorrências > Definir valor */
insert into tb_tipo_divida (nm_divida, vl_divida) values ('Atraso', 0), ('Dano', 0), ('Perda', 0);

/* ---- acesso ao site: e-mail admin@gmail.com / senha admin123 (senha guardada criptografada) ---- */
insert into tb_pessoa (nm_pessoa, nm_email, id_perfil, id_unidade)
values ('admin', 'admin@gmail.com',
        (select id_perfil from tb_perfil where nm_perfil = 'Admin'),
        (select id_unidade from tb_unidade order by id_unidade limit 1));

insert into tb_usuario (nm_login, cd_password, id_pessoa, dt_criacacao_usuario)
values ('admin@gmail.com', '$2y$10$UVkMfzOTjvPwIW1AC1DWLOF/2brN.g./xu7BMn1nxA4DvBOV5SeNu',
        (select id_pessoa from tb_pessoa where nm_email = 'admin@gmail.com'), now());


/* ---- turmas ---- */
insert into tb_curso (nm_curso, nm_modulo, nm_periodo) values
('1DS1', '1º Módulo', 'Manhã'),
('1DS2', '1º Módulo', 'Tarde'),
('2DS1', '2º Módulo', 'Manhã'),
('2DS3', '2º Módulo', 'Noite'),
('3DS1', '3º Módulo', 'Tarde'),
('3DS3', '3º Módulo', 'Noite');

/* ---- pessoas: alunos (e-mails fictícios @exemplo.com, para o envio automático não escrever para ninguém de verdade) ---- */
insert into tb_pessoa (nm_pessoa, nm_email, id_geral, nm_tipo, id_perfil, id_unidade, id_curso) values
('Ana Beatriz Souza', 'ana.souza@exemplo.com', '10701', 'Aluno', (select id_perfil from tb_perfil where nm_perfil = 'Pessoa'), (select id_unidade from tb_unidade order by id_unidade limit 1), (select id_curso from tb_curso where nm_curso = '3DS3' and nm_modulo = '3º Módulo' and nm_periodo = 'Noite')),
('Carlos Eduardo Lima', 'carlos.lima@exemplo.com', '10702', 'Aluno', (select id_perfil from tb_perfil where nm_perfil = 'Pessoa'), (select id_unidade from tb_unidade order by id_unidade limit 1), (select id_curso from tb_curso where nm_curso = '3DS3' and nm_modulo = '3º Módulo' and nm_periodo = 'Noite')),
('Mariana Ferreira Costa', 'mariana.costa@exemplo.com', '10703', 'Aluno', (select id_perfil from tb_perfil where nm_perfil = 'Pessoa'), (select id_unidade from tb_unidade order by id_unidade limit 1), (select id_curso from tb_curso where nm_curso = '3DS3' and nm_modulo = '3º Módulo' and nm_periodo = 'Noite')),
('João Pedro Almeida', 'joao.almeida@exemplo.com', '10704', 'Aluno', (select id_perfil from tb_perfil where nm_perfil = 'Pessoa'), (select id_unidade from tb_unidade order by id_unidade limit 1), (select id_curso from tb_curso where nm_curso = '2DS3' and nm_modulo = '2º Módulo' and nm_periodo = 'Noite')),
('Larissa Oliveira Santos', 'larissa.santos@exemplo.com', '10705', 'Aluno', (select id_perfil from tb_perfil where nm_perfil = 'Pessoa'), (select id_unidade from tb_unidade order by id_unidade limit 1), (select id_curso from tb_curso where nm_curso = '2DS1' and nm_modulo = '2º Módulo' and nm_periodo = 'Manhã')),
('Gabriel Rodrigues Pereira', 'gabriel.pereira@exemplo.com', '10706', 'Aluno', (select id_perfil from tb_perfil where nm_perfil = 'Pessoa'), (select id_unidade from tb_unidade order by id_unidade limit 1), (select id_curso from tb_curso where nm_curso = '1DS1' and nm_modulo = '1º Módulo' and nm_periodo = 'Manhã')),
('Beatriz Martins Carvalho', 'beatriz.carvalho@exemplo.com', '10707', 'Aluno', (select id_perfil from tb_perfil where nm_perfil = 'Pessoa'), (select id_unidade from tb_unidade order by id_unidade limit 1), (select id_curso from tb_curso where nm_curso = '1DS2' and nm_modulo = '1º Módulo' and nm_periodo = 'Tarde')),
('Lucas Henrique Barbosa', 'lucas.barbosa@exemplo.com', '10708', 'Aluno', (select id_perfil from tb_perfil where nm_perfil = 'Pessoa'), (select id_unidade from tb_unidade order by id_unidade limit 1), (select id_curso from tb_curso where nm_curso = '3DS1' and nm_modulo = '3º Módulo' and nm_periodo = 'Tarde')),
('Isabela Ribeiro Nunes', 'isabela.nunes@exemplo.com', '10709', 'Aluno', (select id_perfil from tb_perfil where nm_perfil = 'Pessoa'), (select id_unidade from tb_unidade order by id_unidade limit 1), (select id_curso from tb_curso where nm_curso = '3DS1' and nm_modulo = '3º Módulo' and nm_periodo = 'Tarde')),
('Rafael Gomes Araújo', 'rafael.araujo@exemplo.com', '10710', 'Aluno', (select id_perfil from tb_perfil where nm_perfil = 'Pessoa'), (select id_unidade from tb_unidade order by id_unidade limit 1), (select id_curso from tb_curso where nm_curso = '2DS1' and nm_modulo = '2º Módulo' and nm_periodo = 'Manhã')),
('Prof. Marcos Antônio Teixeira', 'marcos.teixeira@exemplo.com', 'P0001', 'Professor', (select id_perfil from tb_perfil where nm_perfil = 'Pessoa'), (select id_unidade from tb_unidade order by id_unidade limit 1), null);

/* ---- autores ---- */
insert into tb_autor (nm_autor) values
('Machado de Assis'),
('Aluísio Azevedo'),
('José de Alencar'),
('Graciliano Ramos'),
('Clarice Lispector'),
('Jorge Amado'),
('Lima Barreto'),
('Carolina Maria de Jesus'),
('Antoine de Saint-Exupéry'),
('George Orwell'),
('Yuval Noah Harari'),
('Robert C. Martin'),
('Andrew Hunt'),
('Abraham Silberschatz'),
('Andrew S. Tanenbaum'),
('Thomas H. Cormen'),
('Ana Fernanda Gomes Ascencio');

/* ---- livros (cadastro do acervo) ---- */
insert into tb_livro (cd_tombo, nm_livro, dt_livro_adquirido, nm_status_livro, ds_status_livro, nm_genero, id_autor) values
(1001, 'Dom Casmurro', '2023-02-10', 'Emprestado', null, 'Romance', (select id_autor from tb_autor where nm_autor = 'Machado de Assis')),
(1002, 'Dom Casmurro', '2023-02-10', 'Disponível', null, 'Romance', (select id_autor from tb_autor where nm_autor = 'Machado de Assis')),
(1003, 'Memórias Póstumas de Brás Cubas', '2023-02-10', 'Disponível', null, 'Romance', (select id_autor from tb_autor where nm_autor = 'Machado de Assis')),
(1004, 'O Cortiço', '2023-03-05', 'Disponível', null, 'Romance', (select id_autor from tb_autor where nm_autor = 'Aluísio Azevedo')),
(1005, 'Iracema', '2023-03-05', 'Disponível', null, 'Romance', (select id_autor from tb_autor where nm_autor = 'José de Alencar')),
(1006, 'Vidas Secas', '2023-03-05', 'Disponível', null, 'Romance', (select id_autor from tb_autor where nm_autor = 'Graciliano Ramos')),
(1007, 'A Hora da Estrela', '2023-04-18', 'Disponível', null, 'Romance', (select id_autor from tb_autor where nm_autor = 'Clarice Lispector')),
(1008, 'Capitães da Areia', '2023-04-18', 'Disponível', null, 'Romance', (select id_autor from tb_autor where nm_autor = 'Jorge Amado')),
(1009, 'Triste Fim de Policarpo Quaresma', '2023-04-18', 'Avariado', 'Capa rasgada e páginas soltas', 'Romance', (select id_autor from tb_autor where nm_autor = 'Lima Barreto')),
(1010, 'Quarto de Despejo', '2023-05-22', 'Extraviado', 'Extraviado (perda) - não encontrado no inventário', 'Diário', (select id_autor from tb_autor where nm_autor = 'Carolina Maria de Jesus')),
(1011, 'O Pequeno Príncipe', '2023-06-01', 'Emprestado', null, 'Infantojuvenil', (select id_autor from tb_autor where nm_autor = 'Antoine de Saint-Exupéry')),
(1012, '1984', '2023-06-01', 'Disponível', null, 'Ficção científica', (select id_autor from tb_autor where nm_autor = 'George Orwell')),
(1013, 'A Revolução dos Bichos', '2023-06-01', 'Disponível', null, 'Fábula', (select id_autor from tb_autor where nm_autor = 'George Orwell')),
(1014, 'Sapiens: Uma Breve História da Humanidade', '2024-01-15', 'Emprestado', null, 'História', (select id_autor from tb_autor where nm_autor = 'Yuval Noah Harari')),
(2001, 'Código Limpo', '2024-02-20', 'Emprestado', null, 'Didático', (select id_autor from tb_autor where nm_autor = 'Robert C. Martin')),
(2002, 'O Programador Pragmático', '2024-02-20', 'Disponível', null, 'Didático', (select id_autor from tb_autor where nm_autor = 'Andrew Hunt')),
(2003, 'Sistemas de Banco de Dados', '2024-02-20', 'Disponível', null, 'Didático', (select id_autor from tb_autor where nm_autor = 'Abraham Silberschatz')),
(2004, 'Redes de Computadores', '2024-03-11', 'Emprestado', null, 'Didático', (select id_autor from tb_autor where nm_autor = 'Andrew S. Tanenbaum')),
(2005, 'Algoritmos: Teoria e Prática', '2024-03-11', 'Disponível', null, 'Didático', (select id_autor from tb_autor where nm_autor = 'Thomas H. Cormen')),
(2006, 'Lógica de Programação e Estruturas de Dados', '2024-03-11', 'Disponível', null, 'Didático', (select id_autor from tb_autor where nm_autor = 'Ana Fernanda Gomes Ascencio'));

/* ---- empréstimos de exemplo (datas relativas a hoje) ---- */
insert into tb_emprestimo (dt_emprestimo, dt_devolucao_prevista, dt_devolucao, id_pessoa, id_livro, nr_renovacoes) values
(now() - interval 3 day, curdate() + interval 4 day, null, (select id_pessoa from tb_pessoa where id_geral = '10701'), (select id_livro from tb_livro where cd_tombo = 1001), 0),
(now() - interval 6 day, curdate() + interval 1 day, null, (select id_pessoa from tb_pessoa where id_geral = '10702'), (select id_livro from tb_livro where cd_tombo = 2001), 0),
(now() - interval 12 day, curdate() - interval 5 day, null, (select id_pessoa from tb_pessoa where id_geral = '10703'), (select id_livro from tb_livro where cd_tombo = 1014), 0),
(now() - interval 1 day, curdate() + interval 6 day, null, (select id_pessoa from tb_pessoa where id_geral = '10704'), (select id_livro from tb_livro where cd_tombo = 1011), 0),
(now() - interval 9 day, curdate() + interval 5 day, null, (select id_pessoa from tb_pessoa where id_geral = '10708'), (select id_livro from tb_livro where cd_tombo = 2004), 1),
(now() - interval 20 day, curdate() - interval 13 day, curdate() - interval 14 day, (select id_pessoa from tb_pessoa where id_geral = '10705'), (select id_livro from tb_livro where cd_tombo = 1012), 0),
(now() - interval 30 day, curdate() - interval 23 day, curdate() - interval 24 day, (select id_pessoa from tb_pessoa where id_geral = '10706'), (select id_livro from tb_livro where cd_tombo = 1006), 0),
(now() - interval 40 day, curdate() - interval 33 day, curdate() - interval 34 day, (select id_pessoa from tb_pessoa where id_geral = '10707'), (select id_livro from tb_livro where cd_tombo = 1013), 0),
(now() - interval 25 day, curdate() - interval 18 day, curdate() - interval 18 day, (select id_pessoa from tb_pessoa where id_geral = '10709'), (select id_livro from tb_livro where cd_tombo = 1001), 0),
(now() - interval 12 day, curdate() - interval 5 day, curdate() - interval 9 day, (select id_pessoa from tb_pessoa where id_geral = '10710'), (select id_livro from tb_livro where cd_tombo = 1005), 0),
(now() - interval 14 day, curdate() - interval 7 day, curdate() - interval 5 day, (select id_pessoa from tb_pessoa where id_geral = '10701'), (select id_livro from tb_livro where cd_tombo = 1008), 0),
(now() - interval 50 day, curdate() - interval 43 day, curdate() - interval 44 day, (select id_pessoa from tb_pessoa where id_geral = '10702'), (select id_livro from tb_livro where cd_tombo = 2002), 0),
(now() - interval 70 day, curdate() - interval 63 day, curdate() - interval 64 day, (select id_pessoa from tb_pessoa where id_geral = '10704'), (select id_livro from tb_livro where cd_tombo = 1004), 0);

/* ===================== fim dos dados iniciais ===================== */





/*insert into tb_alun(cd_rm, nm_aluno) 
values();

drop database arquibooks;

SELECT * 
FROM tb_aluno as a
	join tb_curso as c ON c.id_aluno = a.id_aluno;*/
