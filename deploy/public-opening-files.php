<?php

// Invoked solely by the exact-release locked shell executor. Never print
// environment contents, exceptions, configuration cache or credentials.
use App\Support\PublicOpeningReadiness;
use App\Support\PublicOpeningTransition;

require dirname(__DIR__).'/vendor/autoload.php';

try {
    $app = dirname(__DIR__, 3);
    $sha = basename(dirname(__DIR__));
    $path = $app.'/opening-boundary.json';
    $environment = $app.'/shared/.env';
    if (! preg_match('/^[a-f0-9]{40}$/D', $sha) || realpath($app.'/current') !== dirname(__DIR__)
        || ! is_file($environment) || is_link($environment)) {
        throw new RuntimeException('Not the exact active release.');
    }
    $action = $argv[1] ?? '';
    if ($action === 'read' && $argc === 2) {
        $boundary = PublicOpeningTransition::readBoundary($path);
        echo $boundary === null ? "none\n" : implode(':', [
            $boundary['stage'], $boundary['sha'], $boundary['run'], $boundary['phase'],
            $boundary['property'] ? 'true' : 'false', $boundary['activity'] ? 'true' : 'false', $boundary['expires'],
        ])."\n";
    } elseif ($action === 'boundary' && $argc === 8 && in_array($argv[5], ['true', 'false'], true)
        && in_array($argv[6], ['true', 'false'], true) && preg_match('/^[0-9]{1,12}$/D', $argv[7])) {
        $boundary = PublicOpeningTransition::boundary($argv[2], $sha, $argv[3], $argv[4], $argv[5] === 'true', $argv[6] === 'true', (int) $argv[7]);
        PublicOpeningTransition::atomicWrite($path, json_encode($boundary, JSON_THROW_ON_ERROR)."\n");
    } elseif ($action === 'environment' && $argc === 5 && in_array($argv[3], ['true', 'false'], true) && in_array($argv[4], ['true', 'false'], true)) {
        $boundary = PublicOpeningTransition::readBoundary($path);
        if ($boundary === null || $boundary['stage'] !== 'blocked' || $boundary['sha'] !== $sha
            || $boundary['phase'] !== $argv[2] || $boundary['property'] !== ($argv[3] === 'true') || $boundary['activity'] !== ($argv[4] === 'true')) {
            throw new RuntimeException('A matching blocked boundary is required.');
        }
        $assignments = $argv[2] === 'private' ? PublicOpeningReadiness::emergencyReclosure()
            : PublicOpeningReadiness::environmentTarget($argv[2], $argv[3] === 'true', $argv[4] === 'true');
        $original = file_get_contents($environment);
        if ($original === false) {
            throw new RuntimeException('Missing environment.');
        }
        PublicOpeningTransition::atomicWrite($environment, PublicOpeningTransition::rewriteEnvironment($original, $assignments));
    } else {
        throw new RuntimeException('Invalid opening file operation.');
    }
} catch (Throwable) {
    fwrite(STDERR, "Opening file operation refused; no private content printed.\n");
    exit(1);
}
