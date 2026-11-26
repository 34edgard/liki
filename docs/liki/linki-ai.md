El plugin `ai.php` está vacío y comentado en `Terminal.php`. Liki ya tiene todo lo necesario para implementarlo sin dependencias externas: `Liki\KitPHP\HttpClient` (`backend/Clases/liki/KitPHP/HttpClient.php`) soporta `postJson()`, tokens, reintentos y timeouts.

## Opciones de backend de IA

| Opción | Pros | Contras |
|---|---|---|
| **Ollama** (local, `localhost:11434`) | Gratis, sin API key, privado, funciona offline | Requiere instalar Ollama y un modelo (llama3, qwen2.5-coder) |
| **Gemini API** | Tier gratuito generoso, solo necesita API key | Requiere internet, datos salen a Google |
| **OpenAI-compatible** (OpenAI, Groq, DeepSeek, etc.) | Una sola implementación sirve para muchos proveedores | De pago (salvo Groq/DeepSeek con límites) |

**Mi recomendación para Liki: API OpenAI-compatible como formato único.** Es el estándar de facto (`POST /chat/completions` con `messages`), y con solo cambiar `baseUrl` + `model` + `apiKey` sirves OpenAI, Groq, DeepSeek, Together, e incluso Ollama (que expone `/v1/chat/completions` compatible). Así el comando no se ata a un proveedor.

## Arquitectura propuesta

```
consol.php → Terminal.php → Plugins/ai.php → Liki\Consola\Ai → HttpClient → API
```

**1. Clase `backend/Clases/liki/Consola/Ai.php`** (sigue el patrón de `Gn`):

```php

```

**2. Plugin `backend/Funciones/Tools/Plugins/ai.php`** (mismo estilo que `gn.php`):

```php

```

**3. Descomentar en `Terminal.php`:**

```php
'ai'=> DelegateFunction::loadData('Tools/Plugins/ai'),
```

## Comandos útiles para Liki

- `ai:ask` — pregunta libre
- `ai:explain <archivo>` — explicar código existente
- `ai:gen <tipo> <nombre> [spec]` — generar modelo/controlador/manejador (complementa a `gn:*`, que genera esqueletos; la IA genera la lógica)
- `ai:review <archivo>` — code review con sugerencias
- `ai:test <clase>` — generar una clase `TestBase` para una clase dada (encaja con la suite que acabas de armar)
- `ai:doc <archivo>` — generar documentación markdown en `docs/liki/`

## Configuración

```bash
# Ollama local (default, sin key)
php consol.php ai:ask "hola"

# Groq / OpenAI / DeepSeek
export AI_BASE_URL=https://api.groq.com/openai/v1
export AI_API_KEY=gsk_...
export AI_MODEL=llama-3.3-70b-versatile
```

Notas:

- `HttpClient::send()` lanza `HttpClientException` si falla; envuelve las llamadas en try/catch para mensajes limpios en consola.
- Ollama sin API key funciona porque `withToken()` solo se aplica si `AI_API_KEY` existe.
- Si quieres streaming de respuestas, `HttpClient` no lo soporta (usa `Http::request` de una sola vez); para empezar, respuesta completa es suficiente.