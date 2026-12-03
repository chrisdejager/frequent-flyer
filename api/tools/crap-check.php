<?php

declare(strict_types=1);

/*
 * The CRAP gate of `make quality`: fails when any method has a CRAP score at
 * or above the limit. PHPUnit writes the Crap4J report but never fails on it;
 * this script does. From flowkey and taskmaster, plus one fix: a report that
 * lists no methods is an error, because a coverage run that measured nothing
 * must not pass (docs/plans/quality-gates/03-program-design.md).
 *
 * Usage: php tools/crap-check.php <crap4j.xml> <limit>
 *   exit 0: every method below the limit
 *   exit 1: one line per method at or above it
 *   exit 2: wrong arguments, the report unreadable, or it lists no methods
 */

function fail(string $message): never
{
    fwrite(STDERR, "CRAP: {$message}\n");
    exit(2);
}

$report = $argv[1] ?? '';
$limit = $argv[2] ?? '';
if ('' === $report || !is_numeric($limit)) {
    fail('usage: php tools/crap-check.php <crap4j.xml> <limit>');
}

// Malformed XML is reported below as one line, not as libxml warnings.
libxml_use_internal_errors(true);
$xml = is_file($report) ? simplexml_load_file($report) : false;
if (false === $xml) {
    fail("cannot read the Crap4J report {$report}");
}

$methods = $xml->xpath('/crap_result/methods/method');
if (!is_array($methods) || [] === $methods) {
    fail("the Crap4J report {$report} lists no methods; did the coverage run measure anything?");
}

$offenders = [];
foreach ($methods as $method) {
    if ((float) $method->crap >= (float) $limit) {
        $offenders[] = sprintf('  %.1f  %s::%s (complexity %s, coverage %s%%)', (float) $method->crap, $method->className, $method->methodName, $method->complexity, $method->coverage);
    }
}

if ([] === $offenders) {
    printf("CRAP: all %d methods below %s.\n", count($methods), $limit);
    exit(0);
}

fwrite(STDERR, sprintf("CRAP: %d method(s) at or above %s; split, test, or both:\n%s\n", count($offenders), $limit, implode("\n", $offenders)));
exit(1);
