-- =====================================================================
-- SISTEMA DE APOIO À DEFESA CIVIL PARA CADASTRO
-- Script DDL (Data Definition Language) - MySQL 8
-- Banco de dados: defesa_civil_cadastro
--
-- Execução:
--   mysql -u root -p < DDL.sql
-- ou abra o arquivo no MySQL Workbench e execute (Ctrl+Shift+Enter).
-- =====================================================================

SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0;
SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0;
SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION';

-- -----------------------------------------------------
-- Schema defesa_civil_cadastro
-- -----------------------------------------------------
CREATE SCHEMA IF NOT EXISTS `defesa_civil_cadastro`
  DEFAULT CHARACTER SET utf8mb4
  DEFAULT COLLATE utf8mb4_unicode_ci;
USE `defesa_civil_cadastro`;

-- -----------------------------------------------------
-- Table `cidade`
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `cidade` (
  `idcidade` INT NOT NULL AUTO_INCREMENT,
  `nome` VARCHAR(100) NOT NULL,
  `UF` CHAR(2) NOT NULL,
  PRIMARY KEY (`idcidade`))
ENGINE = InnoDB;


-- -----------------------------------------------------
-- Table `bairro`
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `bairro` (
  `idbairro` INT NOT NULL AUTO_INCREMENT,
  `nome` VARCHAR(100) NOT NULL,
  `distrito` VARCHAR(60) NOT NULL,
  `zona` ENUM('urbana', 'rural') NOT NULL,
  `cidade_idcidade` INT NOT NULL,
  PRIMARY KEY (`idbairro`),
  INDEX `fk_bairro_cidade1_idx` (`cidade_idcidade` ASC),
  UNIQUE INDEX `nome_UNIQUE` (`nome` ASC),
  CONSTRAINT `fk_bairro_cidade1`
    FOREIGN KEY (`cidade_idcidade`)
    REFERENCES `cidade` (`idcidade`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION)
ENGINE = InnoDB;


-- -----------------------------------------------------
-- Table `endereco`
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `endereco` (
  `idendereco` INT NOT NULL AUTO_INCREMENT,
  `logradouro` VARCHAR(150) NOT NULL,
  `CEP` CHAR(8) NOT NULL,
  `numero` VARCHAR(10) NOT NULL,
  `complemento` VARCHAR(60) NULL,
  `bairro_idbairro` INT NOT NULL,
  PRIMARY KEY (`idendereco`),
  INDEX `fk_endereco_bairro1_idx` (`bairro_idbairro` ASC),
  CONSTRAINT `fk_endereco_bairro1`
    FOREIGN KEY (`bairro_idbairro`)
    REFERENCES `bairro` (`idbairro`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION)
ENGINE = InnoDB;


-- -----------------------------------------------------
-- Table `usuario`
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `usuario` (
  `idusuario` INT NOT NULL AUTO_INCREMENT,
  `email` VARCHAR(200) NOT NULL,
  `senha` VARCHAR(255) NOT NULL,
  `CPF` CHAR(11) NOT NULL,
  `matricula` VARCHAR(20) NOT NULL,
  `telefone` VARCHAR(20) NOT NULL,
  `nome` VARCHAR(200) NOT NULL,
  `ativo` TINYINT(1) NOT NULL DEFAULT 1,
  `endereco_idendereco` INT NOT NULL,
  PRIMARY KEY (`idusuario`),
  UNIQUE INDEX `CPF_UNIQUE` (`CPF` ASC),
  UNIQUE INDEX `matricula_UNIQUE` (`matricula` ASC),
  UNIQUE INDEX `email_UNIQUE` (`email` ASC),
  INDEX `fk_usuario_endereco1_idx` (`endereco_idendereco` ASC),
  CONSTRAINT `fk_usuario_endereco1`
    FOREIGN KEY (`endereco_idendereco`)
    REFERENCES `endereco` (`idendereco`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION)
ENGINE = InnoDB;


-- -----------------------------------------------------
-- Table `agente` (especialização de usuario)
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `agente` (
  `idagente` INT NOT NULL,
  PRIMARY KEY (`idagente`),
  CONSTRAINT `fk_agente_usuario1`
    FOREIGN KEY (`idagente`)
    REFERENCES `usuario` (`idusuario`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION)
ENGINE = InnoDB;


-- -----------------------------------------------------
-- Table `tecnico` (especialização de usuario)
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `tecnico` (
  `idtecnico` INT NOT NULL,
  PRIMARY KEY (`idtecnico`),
  CONSTRAINT `fk_tecnico_usuario`
    FOREIGN KEY (`idtecnico`)
    REFERENCES `usuario` (`idusuario`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION)
ENGINE = InnoDB;


-- -----------------------------------------------------
-- Table `gestor` (especialização de usuario)
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `gestor` (
  `idgestor` INT NOT NULL,
  PRIMARY KEY (`idgestor`),
  CONSTRAINT `fk_gestor_usuario1`
    FOREIGN KEY (`idgestor`)
    REFERENCES `usuario` (`idusuario`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION)
ENGINE = InnoDB;


-- -----------------------------------------------------
-- Table `areaRisco`
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `areaRisco` (
  `idareaRisco` INT NOT NULL AUTO_INCREMENT,
  `codigo` VARCHAR(30) NOT NULL,
  `descricao` VARCHAR(255) NOT NULL,
  `grau` ENUM('baixo', 'medio', 'alto', 'muito_alto') NOT NULL,
  `dataMapeamento` DATE NOT NULL,
  `orgaoMapeamento` VARCHAR(100) NOT NULL,
  `motivoInativacao` VARCHAR(255) NULL,
  `ativo` TINYINT(1) NOT NULL DEFAULT 1,
  `bairro_idbairro` INT NOT NULL,
  `tecnico_idtecnico` INT NOT NULL,
  PRIMARY KEY (`idareaRisco`),
  INDEX `fk_areaRisco_bairro1_idx` (`bairro_idbairro` ASC),
  INDEX `fk_areaRisco_tecnico1_idx` (`tecnico_idtecnico` ASC),
  -- Necessário para a FK composta de ocorrencia (área + bairro)
  UNIQUE INDEX `uq_areaRisco_bairro` (`idareaRisco` ASC, `bairro_idbairro` ASC),
  UNIQUE INDEX `codigo_UNIQUE` (`codigo` ASC),
  CONSTRAINT `fk_areaRisco_bairro1`
    FOREIGN KEY (`bairro_idbairro`)
    REFERENCES `bairro` (`idbairro`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION,
  CONSTRAINT `fk_areaRisco_tecnico1`
    FOREIGN KEY (`tecnico_idtecnico`)
    REFERENCES `tecnico` (`idtecnico`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION)
ENGINE = InnoDB;


-- -----------------------------------------------------
-- Table `imovel`
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `imovel` (
  `idimovel` INT NOT NULL AUTO_INCREMENT,
  `tipoConstrucao` ENUM('alvenaria', 'madeira', 'mista', 'outro') NOT NULL,
  `uso` ENUM('residencial', 'comercial', 'misto') NOT NULL,
  `situacao` ENUM('normal', 'monitorado', 'interditado') NOT NULL DEFAULT 'normal',
  `ativo` TINYINT(1) NOT NULL DEFAULT 1,
  `endereco_idendereco` INT NOT NULL,
  `agente_idagente` INT NOT NULL,
  `areaRisco_idareaRisco` INT NULL,
  PRIMARY KEY (`idimovel`),
  INDEX `fk_imovel_endereco1_idx` (`endereco_idendereco` ASC),
  INDEX `fk_imovel_agente1_idx` (`agente_idagente` ASC),
  INDEX `fk_imovel_areaRisco1_idx` (`areaRisco_idareaRisco` ASC),
  CONSTRAINT `fk_imovel_endereco1`
    FOREIGN KEY (`endereco_idendereco`)
    REFERENCES `endereco` (`idendereco`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION,
  CONSTRAINT `fk_imovel_agente1`
    FOREIGN KEY (`agente_idagente`)
    REFERENCES `agente` (`idagente`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION,
  CONSTRAINT `fk_imovel_areaRisco1`
    FOREIGN KEY (`areaRisco_idareaRisco`)
    REFERENCES `areaRisco` (`idareaRisco`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION)
ENGINE = InnoDB;


-- -----------------------------------------------------
-- Table `familia`
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `familia` (
  `idfamilia` INT NOT NULL AUTO_INCREMENT,
  `email` VARCHAR(200) NOT NULL,
  `nomeResponsavel` VARCHAR(200) NOT NULL,
  `CPFresponsavel` CHAR(11) NOT NULL,
  `telefone` VARCHAR(20) NOT NULL,
  `dataNascimento` DATE NOT NULL,
  `ativo` TINYINT(1) NOT NULL DEFAULT 1,
  `imovel_idimovel` INT NOT NULL,
  `agente_idagente` INT NOT NULL,
  PRIMARY KEY (`idfamilia`),
  INDEX `fk_familia_imovel1_idx` (`imovel_idimovel` ASC),
  INDEX `fk_familia_agente1_idx` (`agente_idagente` ASC),
  CONSTRAINT `fk_familia_imovel1`
    FOREIGN KEY (`imovel_idimovel`)
    REFERENCES `imovel` (`idimovel`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION,
  CONSTRAINT `fk_familia_agente1`
    FOREIGN KEY (`agente_idagente`)
    REFERENCES `agente` (`idagente`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION)
ENGINE = InnoDB;


-- -----------------------------------------------------
-- Table `ocorrencia`
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `ocorrencia` (
  `idocorrencia` INT NOT NULL AUTO_INCREMENT,
  `dataHora` DATETIME NOT NULL,
  `tipoEvento` ENUM('deslizamento_planar', 'queda_rolamento_blocos', 'rastejo', 'erosao', 'inundacao', 'enxurrada', 'corrida_detritos') NOT NULL,
  `origem` ENUM('telefone_199', 'presencial', 'orgao_publico', 'equipe_campo') NULL,
  `urgencia` ENUM('baixa', 'media', 'alta') NOT NULL,
  `status` ENUM('aberta', 'em_atendimento', 'encerrada') NOT NULL DEFAULT 'aberta',
  `descricao` TEXT NULL,
  `bairro_idbairro` INT NOT NULL,
  `areaRisco_idareaRisco` INT NULL,
  `agente_idagente` INT NOT NULL,
  PRIMARY KEY (`idocorrencia`),
  INDEX `fk_ocorrencia_bairro1_idx` (`bairro_idbairro` ASC),
  INDEX `fk_ocorrencia_areaRisco1_idx` (`areaRisco_idareaRisco` ASC, `bairro_idbairro` ASC),
  INDEX `fk_ocorrencia_agente1_idx` (`agente_idagente` ASC),
  CONSTRAINT `fk_ocorrencia_bairro1`
    FOREIGN KEY (`bairro_idbairro`)
    REFERENCES `bairro` (`idbairro`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION,
  -- Garante que a área de risco informada pertence ao mesmo bairro da ocorrência
  CONSTRAINT `fk_ocorrencia_areaRisco1`
    FOREIGN KEY (`areaRisco_idareaRisco` , `bairro_idbairro`)
    REFERENCES `areaRisco` (`idareaRisco` , `bairro_idbairro`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION,
  CONSTRAINT `fk_ocorrencia_agente1`
    FOREIGN KEY (`agente_idagente`)
    REFERENCES `agente` (`idagente`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION)
ENGINE = InnoDB;


-- -----------------------------------------------------
-- Table `vistoria`
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `vistoria` (
  `idvistoria` INT NOT NULL AUTO_INCREMENT,
  `data` DATE NOT NULL,
  `motivo` ENUM('rotina', 'solicitacao', 'ocorrencia') NOT NULL,
  `nivelRisco` ENUM('sem_risco', 'risco_moderado', 'risco_iminente') NOT NULL,
  `observacoes` TEXT NULL,
  `ativo` TINYINT(1) NOT NULL DEFAULT 1,
  `imovel_idimovel` INT NOT NULL,
  `tecnico_idtecnico` INT NOT NULL,
  `ocorrencia_idocorrencia` INT NULL,
  PRIMARY KEY (`idvistoria`),
  INDEX `fk_vistoria_imovel1_idx` (`imovel_idimovel` ASC),
  INDEX `fk_vistoria_tecnico1_idx` (`tecnico_idtecnico` ASC),
  INDEX `fk_vistoria_ocorrencia1_idx` (`ocorrencia_idocorrencia` ASC),
  CONSTRAINT `fk_vistoria_imovel1`
    FOREIGN KEY (`imovel_idimovel`)
    REFERENCES `imovel` (`idimovel`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION,
  CONSTRAINT `fk_vistoria_tecnico1`
    FOREIGN KEY (`tecnico_idtecnico`)
    REFERENCES `tecnico` (`idtecnico`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION,
  CONSTRAINT `fk_vistoria_ocorrencia1`
    FOREIGN KEY (`ocorrencia_idocorrencia`)
    REFERENCES `ocorrencia` (`idocorrencia`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION)
ENGINE = InnoDB;


-- -----------------------------------------------------
-- Table `abrigo`
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `abrigo` (
  `idabrigo` INT NOT NULL AUTO_INCREMENT,
  `nome` VARCHAR(120) NOT NULL,
  `tipo` ENUM('escola', 'ginasio', 'igreja', 'centro_comunitario', 'outro') NOT NULL,
  `capacidade` INT NOT NULL,
  `nomeResponsavel` VARCHAR(200) NOT NULL,
  `telResponsavel` VARCHAR(20) NOT NULL,
  `ativo` TINYINT(1) NOT NULL DEFAULT 1,
  `endereco_idendereco` INT NOT NULL,
  `gestor_idgestor` INT NOT NULL,
  PRIMARY KEY (`idabrigo`),
  INDEX `fk_abrigo_endereco1_idx` (`endereco_idendereco` ASC),
  INDEX `fk_abrigo_gestor1_idx` (`gestor_idgestor` ASC),
  CONSTRAINT `fk_abrigo_endereco1`
    FOREIGN KEY (`endereco_idendereco`)
    REFERENCES `endereco` (`idendereco`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION,
  CONSTRAINT `fk_abrigo_gestor1`
    FOREIGN KEY (`gestor_idgestor`)
    REFERENCES `gestor` (`idgestor`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION)
ENGINE = InnoDB;


-- -----------------------------------------------------
-- Table `acolhimento`
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `acolhimento` (
  `idacolhimento` INT NOT NULL AUTO_INCREMENT,
  `qntPessoas` INT NOT NULL,
  `dataEntrada` DATE NOT NULL,
  `dataSaida` DATE NULL,
  `justificativa` VARCHAR(255) NULL,
  `familia_idfamilia` INT NOT NULL,
  `abrigo_idabrigo` INT NOT NULL,
  `agente_idagente` INT NOT NULL,
  PRIMARY KEY (`idacolhimento`),
  INDEX `fk_acolhimento_familia1_idx` (`familia_idfamilia` ASC),
  INDEX `fk_acolhimento_abrigo1_idx` (`abrigo_idabrigo` ASC),
  INDEX `fk_acolhimento_agente1_idx` (`agente_idagente` ASC),
  CONSTRAINT `fk_acolhimento_familia1`
    FOREIGN KEY (`familia_idfamilia`)
    REFERENCES `familia` (`idfamilia`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION,
  CONSTRAINT `fk_acolhimento_abrigo1`
    FOREIGN KEY (`abrigo_idabrigo`)
    REFERENCES `abrigo` (`idabrigo`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION,
  CONSTRAINT `fk_acolhimento_agente1`
    FOREIGN KEY (`agente_idagente`)
    REFERENCES `agente` (`idagente`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION)
ENGINE = InnoDB;


-- -----------------------------------------------------
-- Table `areaTipologia` (atributo multivalorado de areaRisco)
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `areaTipologia` (
  `tipologia` ENUM('deslizamento_planar', 'queda_rolamento_blocos', 'rastejo', 'erosao', 'inundacao', 'enxurrada', 'corrida_detritos') NOT NULL,
  `areaRisco_idareaRisco` INT NOT NULL,
  PRIMARY KEY (`areaRisco_idareaRisco`, `tipologia`),
  INDEX `fk_areaTipologia_areaRisco1_idx` (`areaRisco_idareaRisco` ASC),
  CONSTRAINT `fk_areaTipologia_areaRisco1`
    FOREIGN KEY (`areaRisco_idareaRisco`)
    REFERENCES `areaRisco` (`idareaRisco`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION)
ENGINE = InnoDB;


-- -----------------------------------------------------
-- Table `sinalInstabilidade` (atributo multivalorado de vistoria)
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `sinalInstabilidade` (
  `sinal` ENUM('trincas_solo', 'degraus_abatimento', 'trincas_moradia_muro', 'arvores_postes_inclinados', 'cicatriz_deslizamento', 'feicao_erosiva', 'proximidade_corrego') NOT NULL,
  `vistoria_idvistoria` INT NOT NULL,
  PRIMARY KEY (`vistoria_idvistoria`, `sinal`),
  INDEX `fk_sinalInstabilidade_vistoria1_idx` (`vistoria_idvistoria` ASC),
  CONSTRAINT `fk_sinalInstabilidade_vistoria1`
    FOREIGN KEY (`vistoria_idvistoria`)
    REFERENCES `vistoria` (`idvistoria`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION)
ENGINE = InnoDB;


-- -----------------------------------------------------
-- Table `ocorrenciaImovel` (associativa N:N)
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `ocorrenciaImovel` (
  `ocorrencia_idocorrencia` INT NOT NULL,
  `imovel_idimovel` INT NOT NULL,
  PRIMARY KEY (`ocorrencia_idocorrencia`, `imovel_idimovel`),
  INDEX `fk_ocorrenciaImovel_imovel1_idx` (`imovel_idimovel` ASC),
  INDEX `fk_ocorrenciaImovel_ocorrencia1_idx` (`ocorrencia_idocorrencia` ASC),
  CONSTRAINT `fk_ocorrenciaImovel_ocorrencia1`
    FOREIGN KEY (`ocorrencia_idocorrencia`)
    REFERENCES `ocorrencia` (`idocorrencia`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION,
  CONSTRAINT `fk_ocorrenciaImovel_imovel1`
    FOREIGN KEY (`imovel_idimovel`)
    REFERENCES `imovel` (`idimovel`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION)
ENGINE = InnoDB;


SET SQL_MODE=@OLD_SQL_MODE;
SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS;
SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS;
