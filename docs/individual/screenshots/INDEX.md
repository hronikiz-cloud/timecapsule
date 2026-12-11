# Скриншоты практики AWS CloudFormation

Скриншоты показывают создание и удаление тестового стека с одной SQS-очередью. Они обрезаны или отредактированы, чтобы не раскрывать персональный email, ARN с номером аккаунта и физические идентификаторы.

1. [`01-template-validation.png`](01-template-validation.png) — AWS CLI: корректный шаблон прошёл проверку, некорректный YAML отклонён.
2. [`02-stack-created.png`](02-stack-created.png) — CloudFormation: стек `ind-cfn-basics`, состояние `CREATE_COMPLETE`.
3. [`03-stack-resource-created.png`](03-stack-resource-created.png) — ресурс `DemoQueue` типа `AWS::SQS::Queue` в стеке.
4. [`04-queue-settings.png`](04-queue-settings.png) — свойства Standard SQS queue, timeout 30 секунд, хранение 1 день и SSE-SQS.
5. [`05-queue-tags.png`](05-queue-tags.png) — теги `Lab=individual` и `Name=ind-cfn-queue-ia2403`.
6. [`06-stack-deleted.png`](06-stack-deleted.png) — стеков больше нет; ресурс получил `DELETE_COMPLETE`.
