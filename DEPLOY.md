# Deploy do Webhook WhatsApp

## Pre-requisitos na VPS
- Docker e Docker Compose instalados
- Porta 3000 liberada no firewall

## Passo a passo

### 1. Enviar os arquivos para a VPS
```bash
# Na sua maquina local
scp -r ./webhook-agent user@IP_DA_VPS:/opt/webhook-agent
```

Ou via git:
```bash
# Na VPS
git clone <seu-repositorio> /opt/webhook-agent
cd /opt/webhook-agent
```

### 2. Configurar as variaveis de ambiente
```bash
cd /opt/webhook-agent
cp .env.example .env
nano .env
```

Preencha:
- `WEBHOOK_SECRET`: string aleatoria (use: `openssl rand -hex 32`)
- `ADMIN_PASSWORD`: senha do painel admin
- `ENCRYPTION_KEY`: exatamente 32 caracteres (use: `openssl rand -hex 16`)

### 3. Subir o container
```bash
docker-compose up -d
```

### 4. Verificar se esta rodando
```bash
docker-compose logs -f
```

### 5. Acessar o painel admin
```
http://IP_DA_VPS:3000/admin
```

---

## Configurar no painel admin

1. Acesse o painel com a senha definida no `.env`
2. Informe a **URL da Evolution API** (ex: `https://evolution.seudominio.com`)
3. Informe a **API Key** da Evolution API
4. Informe o nome da instancia (padrao: `webhook`)
5. Clique em **Salvar**
6. Clique em **Gerar QR Code** e escaneie com o WhatsApp

---

## Usar o webhook no seu sistema PHP

### Requisicao HTTP para o webhook

```php
<?php
$payload = [
    'owner_phone' => '5511999999999', // numero do dono com DDI
    'message'     => "Novo pedido recebido!\n\nCliente: Joao Silva\nTotal: R$ 89,90\nItens:\n- 2x Produto A\n- 1x Produto B",
];

$ch = curl_init('http://IP_DA_VPS:3000/webhook');
curl_setopt_array($ch, [
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => json_encode($payload),
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER     => [
        'Content-Type: application/json',
        'X-Webhook-Secret: SEU_WEBHOOK_SECRET',
    ],
]);
$response = curl_exec($ch);
curl_close($ch);
```

### Estrutura do payload (JSON)
```json
{
    "owner_phone": "5511999999999",
    "message": "Mensagem ja formatada pronta para envio"
}
```

**Campos obrigatorios:**
| Campo | Tipo | Descricao |
|-------|------|-----------|
| `owner_phone` | string | Numero do dono com DDI (ex: 5511999999999) |
| `message` | string | Mensagem pronta para envio |

**Headers obrigatorios:**
| Header | Valor |
|--------|-------|
| `Content-Type` | `application/json` |
| `X-Webhook-Secret` | Valor do `WEBHOOK_SECRET` no `.env` |

### Respostas do webhook
| HTTP | Significado |
|------|-------------|
| 200 | Mensagem enviada com sucesso |
| 400 | Payload invalido ou campos faltando |
| 401 | Secret invalido |
| 502 | Falha ao comunicar com a Evolution API |

---

## Liberar porta no firewall (Ubuntu/Debian)
```bash
ufw allow 3000/tcp
```

## Comandos uteis
```bash
# Ver logs em tempo real
docker-compose logs -f

# Reiniciar
docker-compose restart

# Parar
docker-compose down

# Atualizar apos mudancas no codigo
docker-compose up -d --build
```

---

## Seguranca

- O `WEBHOOK_SECRET` valida que apenas seu sistema pode chamar o webhook
- A API Key da Evolution e armazenada criptografada no banco de dados SQLite
- O diretorio `/data` (banco + logs) nao e acessivel pela web
- A area admin e protegida por senha via sessao PHP

---

## Porta utilizada

O webhook roda na porta **3000**, evitando conflito com as portas 80 e 443 usadas pelo Easypanel e Evolution API.
