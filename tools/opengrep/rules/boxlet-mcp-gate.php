<?php

function gated($tools, string $name, array $arguments, array $key): array
{
    if (!$tools->offers($name, $key)) {
        return ['refused'];
    }
    // ok: boxlet-mcp-gate
    return $tools->call($name, $arguments, $key);
}

function asTheServerDoes(string $name, array $arguments, array $key): array
{
    if (!$this->tools->offers($name, $key)) {
        return [200, 'Unknown tool'];
    }

    // ok: boxlet-mcp-gate
    return [200, $this->tools->call($name, $arguments, $key)];
}

function ungated($tools, string $name, array $arguments, array $key): array
{
    // ruleid: boxlet-mcp-gate
    return $tools->call($name, $arguments, $key);
}

function gateForAnotherName($tools, string $name, array $arguments, array $key): array
{
    if (!$tools->offers('get_site', $key)) {
        return ['refused'];
    }
    // ruleid: boxlet-mcp-gate
    return $tools->call($name, $arguments, $key);
}

function gateThatDoesNotStop($tools, string $name, array $arguments, array $key): array
{
    if (!$tools->offers($name, $key)) {
        error_log('not offered');
    }
    // ruleid: boxlet-mcp-gate
    return $tools->call($name, $arguments, $key);
}

function aNewTool(array $arguments, array $key): array
{
    // ruleid: boxlet-mcp-gate
    return (new McpTools($container))->call('save_menu', $arguments, $key);
}

function notATool($router, $handler, $request): mixed
{
    // ok: boxlet-mcp-gate
    return $router->call($handler, $request, 'en', []);
}
