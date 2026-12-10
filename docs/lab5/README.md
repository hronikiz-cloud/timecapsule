# Лабораторная работа № 5. Облачные базы данных: Amazon RDS

| | |
|---|---|
| **Выполнил** | Иордатий Игнат (Iordatii Ignatie) |
| **Группа** | IA2403 |
| **Проект** | TimeCapsule |
| **Часть** | Базовая и продвинутая |
| **Регион** | eu-north-1 (Stockholm) |
| **Репозиторий** | [hronikiz-cloud/timecapsule](https://github.com/hronikiz-cloud/timecapsule) |

## Цель

Создать приватную PostgreSQL базу в Amazon RDS, проверить подключение, репликацию и point-in-time recovery, а затем перенести базу TimeCapsule с EC2 в RDS. Проверить приложение, внутренний DNS и управляемую остановку через EventBridge Scheduler.

> **Отклонения от условий и ограничения.** Инфраструктура проекта находится в eu-north-1, поэтому RDS создана в этом регионе, хотя в условии указан eu-central-1. Для совместимости с исходной PostgreSQL 16 и утилитами pg_dump/psql выбрана PostgreSQL 16.16-R1. AWS Free plan не разрешил срок хранения backups 7 дней; использован доступный срок 1 день.

## 1. Базовая часть: учебная RDS

### 1.1 Сеть и безопасность

В VPC timecapsule-dev-vpc создана DB subnet group lab5-db-subnets с приватными подсетями 10.19.10.0/24 (eu-north-1a) и 10.19.11.0/24 (eu-north-1b). Созданы lab5-web-sg и lab5-rds-sg. На RDS разрешён входящий PostgreSQL TCP/5432 только от security group клиента. Публичный доступ выключен.

![Subnet group с двумя приватными подсетями](screenshots/61.png)

![Форма создания группы безопасности web](screenshots/62.png)

![Группа lab5-web-sg создана](screenshots/63.png)

![Правило TCP 5432 для RDS с источником client SG](screenshots/64.png)

![Группа lab5-rds-sg создана с одним inbound правилом](screenshots/65.png)

### 1.2 Создание базы и подключение

Создана lab5-db: PostgreSQL 16.16-R1, db.t4g.micro, gp3 20 GiB, Single-AZ, приватная подсеть/VPC. Включены шифрование, automated backups (1 день), копирование тегов в snapshots и auto minor upgrades. Защита от удаления выключена для практики удаления. С app-server endpoint разрешился в приватный IP 10.19.10.230. Подключение psql по TLS 1.3 прошло успешно; SELECT version() показал PostgreSQL 16.16, порт соединения — 5432.

### 1.3 Репликация

В primary создана notes с записями first, second, third. На lab5-db-replica проверено pg_is_in_recovery() = true; чтение успешно, INSERT завершился ожидаемой ошибкой read-only. Строка fourth, добавленная на primary, появилась на replica. CloudWatch показывал ReplicaLag около 28 секунд. После удаления строк на primary таблица на replica также стала пустой: реплика повторяет удаления и не заменяет резервную копию.

![Метрики ReplicaLag и replication slot](screenshots/01.png)

### 1.4 PITR и очистка

Контрольная точка перед удалением: 2026-12-10 20:58:52.940925 UTC. Point-in-time restore создал отдельную lab5-db-restore; в notes восстановились все 4 строки. Реплика и восстановленный экземпляр после проверки удалены. Финальный snapshot и retained backup восстановленной копии удалены. Исходная lab5-db удалена без финального snapshot и без сохранения автоматических backups. В конце список баз и backups учебного этапа пуст.

![Контрольная временная отметка UTC](screenshots/02.png)

![Удаление записей в primary](screenshots/03.png)

![Удалённые записи исчезли на replica](screenshots/04.png)

![Replica удалена](screenshots/05.png)

![Раздел Backup с restore time](screenshots/06.png)

![Latest restore time](screenshots/07.png)

![Обновлённое время восстановления](screenshots/08.png)

![Настройки перед удалением восстановленной копии](screenshots/09.png)

![Восстановленный экземпляр](screenshots/10.png)

![Endpoint восстановленного экземпляра](screenshots/11.png)

![Восстановлены четыре строки notes](screenshots/12.png)

![Подтверждение удаления restore instance](screenshots/13.png)

![Удаление restore instance выполняется](screenshots/14.png)

![Restore instance удалён](screenshots/15.png)

![Backups после удаления](screenshots/16.png)

![Вкладка retained backups](screenshots/17.png)

![Проверка deletion protection перед удалением](screenshots/18.png)

![Удаление исходной учебной базы без snapshot и retention](screenshots/19.png)

![Учебная база удалена](screenshots/20.png)

![Current region backups отсутствуют](screenshots/21.png)

## 2. Продвинутая часть: перенос TimeCapsule

### 2.1 Создание RDS и сетевой доступ

Созданы timecapsule-dev-db-subnets и timecapsule-dev-rds-sg. Входящий TCP/5432 разрешён от timecapsule-dev-web-sg. Создана приватная timecapsule-dev-rds: PostgreSQL 16, db.t4g.micro, gp3 20 GiB, automatic backup retention 1 день.

![Subnet group приложения](screenshots/22.png)

![RDS security group приложения создана](screenshots/23.png)

![Правило PostgreSQL от web security group](screenshots/24.png)

![Security groups сетевого интерфейса app-server](screenshots/25.png)

![Создание RDS приложения](screenshots/26.png)

![RDS приложения доступна](screenshots/27.png)

![Endpoint, VPC и security group RDS](screenshots/28.png)

### 2.2 EventBridge Scheduler

Создано расписание timecapsule-dev-rds-nightly-stop с target RDS StopDBInstance и параметром DbInstanceIdentifier=timecapsule-dev-rds. Роль исполнения: timecapsule-dev-scheduler-role, policy: timecapsule-dev-rds-stop. После проверки разового запуска расписание настроено как повторяющееся: cron 0 23 * * ? * и timezone Europe/Chisinau, то есть ежедневно в 23:00. Flexible time window выключено.

![Форма расписания](screenshots/29.png)

![Выбор target API](screenshots/30.png)

![StopDBInstance не находится в списке templated targets](screenshots/31.png)

![Target StopDBInstance и JSON параметр](screenshots/32.png)

![Настройка состояния расписания](screenshots/33.png)

![IAM permissions для Scheduler](screenshots/34.png)

![Расписание создано и включено](screenshots/35.png)

![RDS переходит в Stopping](screenshots/36.png)

![Recurring cron на 23:00](screenshots/37.png)

![Recurring расписание в списке](screenshots/38.png)

![События RDS, включая остановку](screenshots/39.png)

![RDS остановлена после тестового вызова](screenshots/40.png)

![RDS снова запускается для продолжения работ](screenshots/41.png)

### 2.3 Миграция базы данных

В RDS создан пользователь timecapsule и база timecapsule с владельцем timecapsule. Исходный dump создан на EC2 командой:

    pg_dump -h db.timecapsule.internal -U timecapsule -d timecapsule --no-owner --no-privileges -W -f /tmp/timecapsule.sql

Первый запуск получил timeout, потому что старая EC2 база была остановлена; после её запуска экспорт прошёл, а dump импортирован в RDS. До и после миграции совпали счётчики: 2 пользователя и 3 капсулы. Временный /tmp/timecapsule.sql удалён. Одна промежуточная попытка выполнить shell-команды в приглашении psql отражена в доказательствах; затем команды были запущены из shell.

![Созданы пользователь и база приложения](screenshots/42.png)

![Промежуточный ввод shell-команд внутри psql](screenshots/43.png)

![Импорт dump в RDS: таблицы и строки загружены](screenshots/44.png)

![Счётчики исходной базы: 2 пользователя, 3 капсулы](screenshots/45.png)

![Счётчики RDS совпадают с источником](screenshots/46.png)

### 2.4 DNS, приложение и вывод старой базы из эксплуатации

В приватной hosted zone Route 53 запись db.timecapsule.internal заменена с A на CNAME RDS endpoint. С app-server имя разрешилось в 10.19.11.125. HTTP health endpoint вернул status=ok и db=ok; браузер подтвердил тестовую капсулу. После остановки и завершения прежней EC2 базы timecapsule-dev-db приложение продолжило успешно отвечать через RDS.

![Записи приватной DNS зоны](screenshots/47.png)

![CNAME на RDS endpoint](screenshots/48.png)

![DNS и health check успешны](screenshots/49.png)

![Тестовая капсула запечатана](screenshots/50.png)

![Старая EC2 база остановлена](screenshots/51.png)

![Health check успешен после остановки EC2 базы](screenshots/52.png)

![Старая EC2 база завершена](screenshots/54.png)

![Health check приложения по-прежнему успешен](screenshots/55.png)

### 2.5 CloudTrail, перезапуск и остановка

CloudTrail содержит успешный StopDBInstance от rds.amazonaws.com в eu-north-1 без error code. После этого база снова запущена, перешла в Available, а приложение снова прошло health check. В конце инициирована временная остановка RDS. Последний снимок фиксирует статус Stopping — завершённое состояние Stopped последнего действия не подтверждено. Временная остановка действует максимум 7 дней, затем RDS запускается автоматически; оплачиваемое хранилище и backups сохраняют тарификацию.

![Событие StopDBInstance в AWS](screenshots/53.png)

![Подробности события StopDBInstance в CloudTrail](screenshots/56.png)

![RDS вернулась в Available](screenshots/57.png)

![Health check после запуска RDS успешен](screenshots/58.png)

![Диалог подтверждения временной остановки](screenshots/59.png)

![Последний статус экземпляра — Stopping](screenshots/60.png)

## 3. Итоговая схема

    Пользователь → app-server (PHP) → db.timecapsule.internal → приватная RDS PostgreSQL 16
                                  └──→ приватный S3 uploads
    Bastion ── SSH ──→ app-server
    EventBridge Scheduler (23:00 Europe/Chisinau) ── StopDBInstance ──→ RDS

Сравнение вариантов размещения и обоснование решения приведены в [ADR-0004: Database hosting](../adr/0004-database-hosting.md).

## 4. Итоги

- Подключение к приватной RDS проверено по TLS с EC2.
- Проверены read-only свойства replica и задержка репликации; replica копирует также удаления.
- PITR восстановил состояние до удаления в отдельный экземпляр.
- Перенос TimeCapsule завершился с совпадающими данными: 2 пользователя и 3 капсулы.
- Внутренний DNS сохранил для приложения стабильное имя; health check оставался успешным после вывода старой EC2 базы.
- EventBridge Scheduler успешно остановил RDS, CloudTrail зафиксировал операцию; повторный запуск и health check прошли.
- Фактические ограничения: регион eu-north-1, backup retention 1 день из-за Free plan.
- Последний приложенный кадр показывает Stopping, а не завершённый Stopped.


