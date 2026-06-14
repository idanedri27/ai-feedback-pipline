#!/bin/sh
# Start the Ollama server in the background, wait for it, then pull the model so
# the stack is usable on first boot. Keeps the server as PID 1's foreground job.
set -e

/bin/ollama serve &
SERVER_PID=$!

echo "Waiting for Ollama to be ready..."
until ollama list >/dev/null 2>&1; do
    sleep 1
done

echo "Pulling model: ${OLLAMA_MODEL:-llama3.1:8b}"
ollama pull "${OLLAMA_MODEL:-llama3.1:8b}"

echo "Model ready. Ollama is serving."
wait $SERVER_PID
