# Практика: AWS CloudFormation

## Цель

Создать стандартную очередь SQS из декларативного YAML-шаблона CloudFormation, проверить параметры и теги, показать реакцию CloudFormation на некорректный шаблон и удалить стек вместе с очередью.

CloudFormation сам по себе не тарифицирует операции с ресурсами AWS native providers; оплачиваются созданные ресурсы. SQS тарифицирует запросы, поэтому во время демонстрации используйте только несколько обращений и удалите очередь после проверки. Источники: [AWS CloudFormation FAQ](https://aws.amazon.com/cloudformation/faqs/) и [Amazon SQS pricing](https://aws.amazon.com/sqs/pricing/).

## Перед началом

- AWS CLI установлен и авторизован.
- Регион практики: `eu-north-1` (Stockholm). CloudFormation также доступен в `eu-central-1`.
- Файлы `ind-cfn-queue.yaml` и `ind-cfn-invalid.yaml` находятся рядом с этим документом.
- Новые ресурсы именуются с префиксом `ind-` и имеют тег `Lab=individual`.

## Шаг 1. Проверить доступ AWS CLI

В PowerShell:

```powershell
$null = aws sts get-caller-identity --region eu-north-1
if ($LASTEXITCODE -eq 0) { 'AWS CLI подключён' } else { 'Проверьте авторизацию AWS CLI' }
```

Не публикуйте полный вывод `get-caller-identity`: он содержит идентификаторы аккаунта/роли.

## Шаг 2. Проверить корректный шаблон

```powershell
$template = (Resolve-Path '.\docs\individual\ind-cfn-queue.yaml').Path
aws cloudformation validate-template --region eu-north-1 --template-body "file://$template"
```

Ожидается успешный ответ CloudFormation. Шаблон описывает одну Standard SQS queue: `ind-cfn-queue-ia2403`, visibility timeout 30 секунд, хранение сообщений 1 день и тег `Lab=individual`.

## Шаг 3. Проверить некорректный ввод

```powershell
$invalidTemplate = (Resolve-Path '.\docs\individual\ind-cfn-invalid.yaml').Path
aws cloudformation validate-template --region eu-north-1 --template-body "file://$invalidTemplate"
```

Ожидается ошибка разбора YAML: в файле намеренно пропущено двоеточие после `Resources`. Эта проверка не создаёт стек и AWS-ресурсы. Зафиксируйте текст ошибки, затем продолжайте с правильным шаблоном.

## Шаг 4. Создать стек и очередь

```powershell
aws cloudformation create-stack `
  --region eu-north-1 `
  --stack-name ind-cfn-basics `
  --template-body "file://$template" `
  --tags Key=Lab,Value=individual
```

Дождитесь окончания создания:

```powershell
aws cloudformation wait stack-create-complete --region eu-north-1 --stack-name ind-cfn-basics
```

Успешный результат — стек `CREATE_COMPLETE`. CloudFormation создал очередь SQS из ресурса `AWS::SQS::Queue`.

## Шаг 5. Проверить результаты

Посмотреть статус стека и его Outputs:

```powershell
aws cloudformation describe-stacks `
  --region eu-north-1 `
  --stack-name ind-cfn-basics `
  --query 'Stacks[0].[StackStatus,Outputs]' `
  --output table
```

Получить адрес очереди и проверить её атрибуты/теги:

```powershell
$queueUrl = aws sqs get-queue-url --region eu-north-1 --queue-name ind-cfn-queue-ia2403 --query QueueUrl --output text
aws sqs get-queue-attributes --region eu-north-1 --queue-url $queueUrl --attribute-names VisibilityTimeout MessageRetentionPeriod
aws sqs list-queue-tags --region eu-north-1 --queue-url $queueUrl
```

В фактически выполненной работе валидация и создание стека выполнялись AWS CLI из PowerShell. Результаты проверялись в AWS Console: CloudFormation → Stacks → `ind-cfn-basics` → **Resources**; в SQS проверены стандартный тип, timeout, срок хранения, SSE-SQS и теги. Для повторения только через консоль откройте CloudFormation → **Create stack** → **With new resources (standard)** → загрузите `ind-cfn-queue.yaml`, задайте имя `ind-cfn-basics`, добавьте тег `Lab=individual`, пройдите страницы конфигурации/проверки и нажмите **Submit**. Некорректный YAML в консоли можно проверить через CloudFormation **Validate template**; в этой работе фактическая проверка ошибки сделана CLI.

Выполненные проверки: корректный шаблон прошёл `validate-template`; некорректный шаблон завершился `ValidationError` с указанием неправильного YAML (строка 4, столбец 12); стек получил `CREATE_COMPLETE`; SQS Console показала указанные настройки и теги.

## Шаг 6. Удалить практические ресурсы

Удалите стек: CloudFormation → Stacks → `ind-cfn-basics` → **Delete**. Дождитесь `DELETE_COMPLETE`. Удаление стека удалит управляемую им очередь. В этой работе удаление выполнено через консоль; итоговый экран показал `Stacks (0)` и `DELETE_COMPLETE` для ресурса.

Проверить, что очередь удалена:

```powershell
aws sqs get-queue-url --region eu-north-1 --queue-name ind-cfn-queue-ia2403
```

Ожидается `QueueDoesNotExist` (если AWS CLI вернёт `NonExistentQueue`, это также подтверждает удаление). Не удаляйте другие ресурсы или очереди, не созданные этой практикой.

## Фактический итог и затраты

- Стек `ind-cfn-basics` создан, затем удалён; ресурсов этого эксперимента в стеке больше нет.
- Создана одна пустая Standard SQS queue с тегом `Lab=individual`; сообщения не отправлялись.
- Использовано несколько операций валидации, управления стеком и чтения настроек. Ожидаемая стоимость — $0 при нахождении запросов в доступном бесплатном лимите SQS; фактический счёт/Cost Explorer после задержки не проверен.
- Доказательства сохранены в [`screenshots/INDEX.md`](screenshots/INDEX.md).

## Источник шаблона

- [AWS::SQS::Queue resource reference](https://docs.aws.amazon.com/AWSCloudFormation/latest/TemplateReference/aws-resource-sqs-queue.html)
- [Create an SQS queue using CloudFormation](https://docs.aws.amazon.com/AWSSimpleQueueService/latest/SQSDeveloperGuide/create-queue-cloudformation.html)
