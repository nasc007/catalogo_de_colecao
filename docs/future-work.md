# Pendências para próximas etapas

## Histórico de alterações

- Definir uma tabela de histórico vinculada aos itens e registrar alterações relevantes.
- Disponibilizar o histórico pela API e exibi-lo nos detalhes do item.
- Definir como o histórico será mantido quando um item for excluído.

## Escritas offline e sincronização

- Implementar rascunhos ou uma fila local de operações enquanto o dispositivo estiver offline.
- Sincronizar ao reconectar, com tratamento explícito de falhas e conflitos.
- Definir idempotência e feedback de status para operações pendentes.
- Até lá, a interface permanece somente para leitura offline e bloqueia alterações sem conexão.
