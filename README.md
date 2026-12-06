# Sistema de Apoio à Defesa Civil de Alegre (ES)

Aplicação web para cadastro e acompanhamento de áreas de risco no município de Alegre (ES). A Defesa Civil registra áreas de risco, imóveis, famílias, vistorias, ocorrências e abrigos em um banco de dados relacional e consulta tudo em um só lugar, incluindo um mapa das áreas.

Trabalho acadêmico apresentado ao Departamento de Computação do Centro de Ciências Exatas, Naturais e da Saúde (CCENS) da Universidade Federal do Espírito Santo, na disciplina de Banco de Dados do curso de Sistemas de Informação. Alegre (ES), 2026.

## Equipe

- Fernanda Paula de Paulo
- Jean Monteiro Trigo
- Juliana Felix da Silva Batista
- Milleny Nunes de Vidal
- Thiago Evanil Sales e Sousa

## Perfis de usuário

Cada usuário tem um único perfil, e cada perfil cadastra uma parte dos dados. Todos os perfis consultam as telas do sistema.

| Perfil | Cadastra e altera |
|---|---|
| Agente da Defesa Civil | Imóveis, famílias e ocorrências |
| Técnico vistoriador | Áreas de risco e vistorias |
| Gestor | Usuários, bairros e abrigos |

Os cadastros não são apagados: o registro é inativado e pode ser reativado pelo mesmo perfil que o inativou. Vistorias só podem ser editadas, e bairros não podem ser excluídos.

## Requisitos funcionais

| Código | Requisito | Situação |
|---|---|---|
| F1 | Autenticar usuário | Implementado |
| F2 | Gerenciar usuários | Implementado |
| F3 | Gerenciar famílias residentes | Implementado |
| F4 | Gerenciar bairros e localidades | Implementado |
| F5 | Gerenciar áreas de risco | Implementado |
| F6 | Gerenciar vistorias | Implementado |
| F7 | Gerenciar imóveis | Implementado |
| F8 | Atualizar situação do imóvel | Implementado |
| F9 | Gerenciar ocorrência | Implementado |
| F10 | Gerenciar abrigos | Implementado |
| F11 | Registrar acolhimento | Só no banco (tabela `acolhimento`), sem tela |

Algumas regras que o sistema aplica:

- a situação do imóvel (normal, monitorado ou interditado) muda a cada vistoria, na mesma transação que grava a vistoria;
- vistoria com parecer de risco iminente exige descrição e mostra as famílias ativas do imóvel;
- a vistoria só tem ocorrência vinculada quando o motivo é "ocorrência";
- o status da ocorrência só avança (aberta, em atendimento, encerrada);
- datas de vistoria e ocorrência não podem ser futuras;
- a área de risco de um imóvel ou de uma ocorrência precisa ser do mesmo bairro;
- a sessão expira após 30 minutos sem uso.

## Tecnologias

- MySQL 8.0
- PHP 8.2 com PDO (consultas parametrizadas e transações)
- HTML, CSS e JavaScript, sem framework
- Leaflet e OpenStreetMap para o mapa
- XAMPP (Apache) para rodar localmente
- MySQL Workbench para o modelo relacional

## Modelo do banco de dados

O banco tem 17 tabelas: `cidade`, `bairro`, `endereco`, `usuario`, `agente`, `tecnico`, `gestor`, `areaRisco`, `areaTipologia`, `imovel`, `familia`, `ocorrencia`, `ocorrenciaImovel`, `vistoria`, `sinalInstabilidade`, `abrigo` e `acolhimento`.

Agente, técnico e gestor são especializações de `usuario`. Tipologias de risco e sinais de instabilidade são atributos multivalorados, guardados em tabelas próprias. A ocorrência usa uma chave estrangeira composta para garantir que a área de risco informada fica no mesmo bairro da ocorrência.

![Modelo relacional](modelo_relacional_defesa_civil.png)

O modelo editável está em `modelo_relacional_defesa_civil.mwb` (abra no MySQL Workbench). A versão `modelo_relacional_defesa_civil.svg` pode ser ampliada sem perder qualidade.

## Como rodar

Você precisa do XAMPP (só o Apache e o PHP) e do MySQL 8.0.

1. Copie a pasta do projeto para `C:\xampp\htdocs\trabalho_bd_defesa_civil`.
2. Crie o banco e carregue os dados de teste, nesta ordem:

   ```
   mysql -u root -p --default-character-set=utf8mb4 < DDL.sql
   mysql -u root -p --default-character-set=utf8mb4 < DML.sql
   ```

   No MySQL Workbench, abra cada arquivo e execute com Ctrl+Shift+Enter.

3. Se o seu MySQL usa outro usuário, senha ou porta, ajuste as constantes no início de `config/database.php`. O padrão é `root` sem senha, na porta 3306, banco `defesa_civil_cadastro`.
4. Inicie o Apache no painel do XAMPP e abra `http://localhost/trabalho_bd_defesa_civil/`.

Para abrir pelo celular, conecte o celular na mesma rede Wi-Fi do computador e use o IP do computador no lugar de `localhost`, por exemplo `http://192.168.0.10/trabalho_bd_defesa_civil/`. O firewall do Windows precisa liberar o Apache, e algumas redes públicas bloqueiam a comunicação entre aparelhos.

## Usuários de teste

O `DML.sql` cria três usuários, um de cada perfil. A senha de todos é `Senha@123`.

| E-mail | Perfil |
|---|---|
| agente@teste.com | Agente |
| tecnico@teste.com | Técnico vistoriador |
| gestor@teste.com | Gestor |

Os outros 147 usuários do script usam a mesma senha. Pessoas, CPFs, e-mails e telefones dos dados de teste são fictícios, e os nomes de bairros e ruas são ilustrativos.

## Estrutura do projeto

```
trabalho_bd_defesa_civil/
├── index.html                  telas, estilos e JavaScript da aplicação
├── DDL.sql                     criação do banco e das tabelas
├── DML.sql                     dados de teste
├── modelo_relacional_defesa_civil.mwb / .png / .svg
├── config/
│   └── database.php            conexão, sessão e validações
├── api/                        um arquivo PHP por recurso
│   ├── auth.php                login, sessão e logout
│   ├── areas.php  imoveis.php  familias.php  vistorias.php
│   ├── ocorrencias.php  abrigos.php  bairros.php  usuarios.php
│   ├── lookups.php             listas para os campos de seleção
│   └── painel.php              números do painel inicial
└── assets/
    ├── js/api.js               chamadas à API e mensagens na tela
    └── coordenadas.json        coordenadas de bairros e distritos para o mapa
```

A interface funciona no computador, no tablet e no celular. Em telas de até 1024 px o menu lateral abre pelo botão ☰ e as tabelas viram cartões.

## Limitações conhecidas

- O registro de acolhimento de famílias em abrigos (F11) existe no banco, mas ainda não tem tela.
- As áreas de risco aparecem no mapa pela posição aproximada do bairro ou do distrito, porque o banco não guarda as coordenadas de cada área.
