// Runs inside the Claude app, and passes its messages on to MakerTracker. The Claude app only connects to
// addresses on the internet by itself, and this reaches one on the home network.
//
// Each line on stdin is a message from Claude, and each line on stdout is an answer.
const readline = require('node:readline');

const address = (process.env.MAKERTRACKER_URL ?? '').trim().replace(/\/+$/, '');
const token = (process.env.MAKERTRACKER_TOKEN ?? '').trim();

const send = (message) => process.stdout.write(JSON.stringify(message) + '\n');

// An answer that Claude can read out. Only a tool call can have one. Other messages get an error.
function sendProblem(message, text) {
    if (message.id === undefined) {
        return;
    }

    send(message.method === 'tools/call'
        ? { jsonrpc: '2.0', id: message.id, result: { content: [{ type: 'text', text }], isError: true } }
        : { jsonrpc: '2.0', id: message.id, error: { code: -32000, message: text } });
}

// Newer versions of the protocol want these repeated in the headers.
function headersFor(message) {
    const params = message.params ?? {};
    const version = params._meta?.['io.modelcontextprotocol/protocolVersion'];
    const name = params.name ?? params.uri;

    return {
        'Content-Type': 'application/json',
        Accept: 'application/json, text/event-stream',
        Authorization: `Bearer ${token}`,
        ...(version && { 'MCP-Protocol-Version': version }),
        ...(version && message.method && { 'Mcp-Method': message.method }),
        ...(version && typeof name === 'string' && { 'Mcp-Name': name }),
    };
}

async function passOn(message) {
    let response;

    try {
        response = await fetch(`${address}/mcp`, {
            method: 'POST',
            headers: headersFor(message),
            body: JSON.stringify(message),
            // A redirect would turn this into a GET.
            redirect: 'manual',
        });
    } catch {
        return sendProblem(message, `MakerTracker can't be reached at ${address}. This computer has to be on the home network.`);
    }

    if (response.status >= 300 && response.status < 400) {
        return sendProblem(message, `${address} sends visitors to another address. Enter that one in the settings of the extension.`);
    }

    if (response.headers.get('content-type')?.includes('text/event-stream')) {
        return passOnStream(response);
    }

    const text = await response.text();

    if (text === '') {
        return;
    }

    let answer;

    try {
        answer = JSON.parse(text);
    } catch {
        answer = {};
    }

    return answer.jsonrpc === '2.0'
        ? send(answer)
        : sendProblem(message, answer.message || `MakerTracker answered with error ${response.status}.`);
}

async function passOnStream(response) {
    const decoder = new TextDecoder();
    let rest = '';

    for await (const part of response.body) {
        const lines = (rest + decoder.decode(part, { stream: true })).split('\n');
        rest = lines.pop();
        lines.filter((line) => line.startsWith('data:')).forEach((line) => send(JSON.parse(line.slice(5))));
    }
}

readline.createInterface({ input: process.stdin }).on('line', (line) => {
    let message;

    try {
        message = JSON.parse(line);
    } catch {
        return;
    }

    passOn(message).catch((error) => sendProblem(message, `Something went wrong: ${error.message}`));
});
