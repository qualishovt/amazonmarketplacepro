<?php
/**
 * IntelliPresta relay — access log archiving and review.
 *
 * Amazon's Data Protection Policy asks for audit logs with at least
 * bi-weekly review and a minimum of 12 months retention. The hosting
 * provider rotates its logs on a much shorter cycle, so this keeps our own
 * copy of the lines that concern the relay, and makes the review a job of
 * minutes rather than reading raw Apache logs.
 *
 *   php log-archive.php archive          append new relay lines, prune >12 months
 *   php log-archive.php review           summarise the last 14 days
 *   php log-archive.php review --days=30 summarise a different window
 *   php log-archive.php status           what is archived, and how far back
 *
 * Run "archive" daily from cron. Run "review" fortnightly and read it.
 *
 * SCOPE. These are web server access lines for the relay endpoints. They
 * contain request paths, status codes and client addresses. They do not
 * contain Amazon Information, because the relay never receives any - it
 * exchanges a token and returns it. Refresh tokens travel in POST bodies,
 * which Apache does not log.
 */

if (PHP_SAPI !== 'cli') {
    header('HTTP/1.1 403 Forbidden');
    exit("Forbidden\n");
}

define('RETENTION_MONTHS', 12);
// Refused requests from one address in one daily run that raise an alert.
define('DENIED_ALERT_THRESHOLD', 50);

/**
 * Where our archives live. Outside the web root - and this refuses to run
 * rather than settle for anywhere else.
 *
 * The first version fell back to dirname(dirname(__FILE__)) when HOME was
 * unset, which on a cPanel account resolves to public_html: it would have
 * written a year of access logs into a web-served directory. Cron does not
 * always set HOME, so that fallback was reachable. Refusing is the only
 * sensible behaviour when the safe location cannot be determined - a missed
 * archive run is visible at the next review, whereas logs quietly published
 * to the web are not.
 */
$archiveDir = getenv('IPRESTA_LOG_DIR');
if (!$archiveDir) {
    $home = getenv('HOME');
    if (!$home) {
        fwrite(STDERR, "HOME is not set, so the archive location cannot be determined.\n");
        fwrite(STDERR, "Refusing to guess: the obvious guess is inside the web root.\n");
        fwrite(STDERR, "Set IPRESTA_LOG_DIR to a directory outside public_html.\n");
        exit(1);
    }
    $archiveDir = $home . '/spapi-logs';
}

/**
 * Never write the archive anywhere a web server might serve it.
 *
 * Checked against the resolved path, so a symlinked or relative
 * IPRESTA_LOG_DIR cannot slip past it either.
 */
$resolvedArchive = realpath($archiveDir);
if ($resolvedArchive === false) {
    $resolvedArchive = realpath(dirname($archiveDir));
    if ($resolvedArchive !== false) {
        $resolvedArchive .= '/' . basename($archiveDir);
    }
}
$checkPath = strtr($resolvedArchive === false ? $archiveDir : $resolvedArchive,
    DIRECTORY_SEPARATOR, '/');
foreach (array('/public_html/', '/www/', '/htdocs/', '/public/') as $webRoot) {
    if (strpos($checkPath . '/', $webRoot) !== false) {
        fwrite(STDERR, "Refusing to use $archiveDir: it is inside a web-served directory.\n");
        fwrite(STDERR, "Archived access logs must not be reachable over HTTP.\n");
        fwrite(STDERR, "Set IPRESTA_LOG_DIR to a directory outside the web root.\n");
        exit(1);
    }
}

/** Paths that identify a request as ours. */
$relayPaths = array('/spapi/', '/ebay/');

/**
 * Candidate locations for the live access log on cPanel hosting.
 * The first readable match wins; IPRESTA_ACCESS_LOG overrides everything.
 *
 * @return array
 */
function candidateLogs()
{
    $override = getenv('IPRESTA_ACCESS_LOG');
    if ($override) {
        return array($override);
    }

    $home = getenv('HOME');
    if (!$home) {
        return array();
    }

    $found = array();
    foreach (array($home . '/access-logs', $home . '/logs') as $dir) {
        if (!is_dir($dir)) {
            continue;
        }
        foreach ((array) scandir($dir) as $f) {
            if ($f === '.' || $f === '..') {
                continue;
            }
            // Skip already-rotated archives; we read the live logs.
            if (substr($f, -3) === '.gz') {
                continue;
            }
            $path = $dir . '/' . $f;
            if (is_file($path) && is_readable($path)) {
                $found[] = $path;
            }
        }
    }

    return $found;
}

/** @return bool whether the line is a request to a relay endpoint */
function isRelayLine($line, $relayPaths)
{
    foreach ($relayPaths as $p) {
        if (strpos($line, $p) !== false) {
            return true;
        }
    }
    return false;
}

/**
 * Is this request asking for something that must never be served?
 *
 * A plain substring list is what this started as, and it missed a real probe:
 * a scanner asked for /spapi/.ipresta-key - the actual name of the key file -
 * and the pattern only knew about ".key", not "-key". The deny rules refused
 * it correctly, but the review that exists to surface such probes stayed
 * silent. These rules are deliberately broader than the deny list: a false
 * positive costs a glance, a false negative costs the thing this is for.
 *
 * @param string $path Request path, query string already stripped
 * @return bool
 */
function isProtectedTarget($path)
{
    $name = strtolower(basename($path));

    // Anything dot-prefixed: .env, .git, .htaccess, .ipresta-key.
    if ($name !== '' && $name[0] === '.') {
        return true;
    }

    // The files the deny rules name explicitly.
    $exact = array(
        'config.php', 'config.sample.php', 'secrets.php',
        'secret-tool.php', 'log-archive.php', 'guard.php', 'connect-state.php',
    );
    if (in_array($name, $exact, true)) {
        return true;
    }

    // Key material by extension, wherever it ends up.
    if (preg_match('/\.(key|pem|env|p12|pfx|crt)$/', $name)) {
        return true;
    }

    // Anything that merely looks like a credential. Catches ipresta.key,
    // .ipresta-key, backup-secrets.php, id_rsa, wp-config.php and the rest
    // of what scanners routinely walk through.
    return (bool) preg_match('/(key|secret|passwd|password|credential|id_rsa|\benv\b)/', $name);
}

/**
 * A log line without the query strings of the request and the referrer. They
 * hold one-time codes and connection states, which a year's archive does not
 * need: the path is enough to review.
 *
 * @return string
 */
function withoutQuery($line)
{
    return preg_replace('/\?[^\s"]*/', '?...', $line);
}

/**
 * Parse an Apache combined log line.
 *
 * @return array|null
 */
function parseLine($line)
{
    if (!preg_match('/^(\S+) \S+ \S+ \[([^\]]+)\] "(\S+) (\S+)[^"]*" (\d{3}) (\S+)/', $line, $m)) {
        return null;
    }
    return array(
        'ip' => $m[1],
        'time' => $m[2],
        'method' => $m[3],
        'path' => $m[4],
        'status' => (int) $m[5],
        'bytes' => $m[6],
    );
}

/**
 * Summarise refused token and scheduler requests since $since, and delete
 * refusal logs past the retention period.
 *
 * @param int $since
 */
function reviewRefused($since)
{
    // Refused token and scheduler requests, written by guard.php. The
    // eBay relay's guard keeps its own folder (ebay-failures), so its
    // rate counters stay apart from Amazon's; both are kept 12 months.
    $connectDir = getenv('IPRESTA_CONNECT_DIR') ? getenv('IPRESTA_CONNECT_DIR') : getenv('HOME') . '/ipresta-connect';
    $refused = array();
    $failureLogs = array_merge(
        (array) glob($connectDir . '/failures/*.log'),
        (array) glob($connectDir . '/ebay-failures/*.log')
    );
    foreach ($failureLogs as $f) {
        if (basename($f, '.log') < gmdate('Y-m', strtotime('-' . RETENTION_MONTHS . ' months'))) {
            unlink($f);
            continue;
        }
        foreach (file($f, FILE_IGNORE_NEW_LINES) as $line) {
            $c = explode("\t", $line);
            if (count($c) === 5 && strtotime($c[0] . ' UTC') >= $since) {
                $k = (basename(dirname($f)) === 'ebay-failures' ? 'ebay    ' : 'amazon  ') . $c[1] . '  ' . $c[2] . '  ' . $c[4];
                $refused[$k] = isset($refused[$k]) ? $refused[$k] + 1 : 1;
            }
        }
    }
    echo "\nRefused token and scheduler requests (" . array_sum($refused) . "):\n";
    arsort($refused);
    foreach (array_slice($refused, 0, 20, true) as $k => $v) {
        printf("  %-60s %d\n", $k, $v);
    }
}

$command = isset($argv[1]) ? $argv[1] : '';

switch ($command) {
    case 'archive':
        if (!is_dir($archiveDir) && !@mkdir($archiveDir, 0700, true)) {
            fwrite(STDERR, "Cannot create archive directory: $archiveDir\n");
            exit(1);
        }
        @chmod($archiveDir, 0700);

        $logs = candidateLogs();
        if (!$logs) {
            fwrite(STDERR, "No readable access log found. Set IPRESTA_ACCESS_LOG to its path.\n");
            exit(1);
        }

        // Remember how far we read each log, so a daily run appends rather
        // than duplicating. Logs are rotated in place, so a file that shrank
        // has been rotated and is read from the start.
        $stateFile = $archiveDir . '/.offsets.json';
        $offsets = array();
        if (is_readable($stateFile)) {
            $decoded = json_decode((string) file_get_contents($stateFile), true);
            if (is_array($decoded)) {
                $offsets = $decoded;
            }
        }

        $added = 0;
        $buckets = array();
        // Alerts on the lines read in this run. They go to stderr, which cron
        // mails, so suspicious activity is reported the day it happens rather
        // than at the next fortnightly review.
        $alerts = array();
        $deniedByIp = array();
        foreach ($logs as $log) {
            $size = filesize($log);
            $from = isset($offsets[$log]) ? (int) $offsets[$log] : 0;
            if ($from > $size) {
                $from = 0; // rotated
            }
            $fh = @fopen($log, 'rb');
            if (!$fh) {
                continue;
            }
            fseek($fh, $from);
            while (($line = fgets($fh)) !== false) {
                if (!isRelayLine($line, $relayPaths)) {
                    continue;
                }
                $p = parseLine($line);
                if ($p) {
                    $path = preg_replace('/\?.*$/', '', $p['path']);
                    // A file that must never be served was served.
                    if (isProtectedTarget($path) && $p['status'] >= 200 && $p['status'] < 300) {
                        $alerts[] = sprintf('protected file served: %s %s %d from %s at %s',
                            $p['method'], $path, $p['status'], $p['ip'], $p['time']);
                    }
                    if (in_array($p['status'], array(401, 403, 429), true)) {
                        $deniedByIp[$p['ip']] = isset($deniedByIp[$p['ip']]) ? $deniedByIp[$p['ip']] + 1 : 1;
                    }
                }
                $month = $p ? date('Y-m', strtotime($p['time'])) : date('Y-m');
                if (!isset($buckets[$month])) {
                    $buckets[$month] = '';
                }
                $buckets[$month] .= withoutQuery($line);
                $added++;
            }
            $offsets[$log] = ftell($fh);
            fclose($fh);
        }

        foreach ($buckets as $month => $data) {
            $file = $archiveDir . '/' . $month . '.log';
            file_put_contents($file, $data, FILE_APPEND | LOCK_EX);
            @chmod($file, 0600);
        }

        file_put_contents($stateFile, json_encode($offsets));
        @chmod($stateFile, 0600);

        // Archives written before December 2026 still had query strings.
        $marker = $archiveDir . '/.queries-removed';
        if (!is_file($marker)) {
            foreach ((array) glob($archiveDir . '/*.log') as $f) {
                $tmp = $f . '.tmp';
                $in = fopen($f, 'rb');
                $out = fopen($tmp, 'wb');
                while (($line = fgets($in)) !== false) {
                    fwrite($out, withoutQuery($line));
                }
                fclose($in);
                fclose($out);
                chmod($tmp, 0600);
                rename($tmp, $f);
            }
            touch($marker);
        }

        // Prune anything past the retention window.
        $cutoff = date('Y-m', strtotime('-' . RETENTION_MONTHS . ' months'));
        $pruned = 0;
        foreach ((array) glob($archiveDir . '/*.log') as $f) {
            if (basename($f, '.log') < $cutoff) {
                unlink($f);
                $pruned++;
            }
        }

        // Many refused requests from one address: someone guessing tokens or
        // walking the protected files.
        foreach ($deniedByIp as $ip => $n) {
            if ($n >= DENIED_ALERT_THRESHOLD) {
                $alerts[] = sprintf('%d refused requests (401/403/429) from %s since the last run', $n, $ip);
            }
        }
        foreach ($alerts as $a) {
            fwrite(STDERR, 'ALERT: ' . $a . "\n");
        }
        if ($alerts) {
            fwrite(STDERR, "Check the lines in the archive and follow incident-response.md if the cause is not known.\n");
        }

        printf("archived %d relay request(s) from %d log file(s); pruned %d month(s) past %d-month retention; %d alert(s)\n",
            $added, count($logs), $pruned, RETENTION_MONTHS, count($alerts));
        break;

    case 'review':
        $days = 14;
        foreach ($argv as $a) {
            if (preg_match('/^--days=(\d+)$/', $a, $m)) {
                $days = (int) $m[1];
            }
        }
        $since = strtotime('-' . $days . ' days');

        $rows = array();
        foreach ((array) glob($archiveDir . '/*.log') as $f) {
            foreach (file($f) as $line) {
                $p = parseLine($line);
                if (!$p || strtotime($p['time']) < $since) {
                    continue;
                }
                $rows[] = $p;
            }
        }

        printf("Relay access review - last %d days (%d requests)\n\n", $days, count($rows));
        if (!$rows) {
            echo "No relay requests in the window.\n";
            echo "For a relay with no merchants connected yet, this is expected.\n";
            reviewRefused($since);
            break;
        }

        $byEndpoint = array();
        $byStatus = array();
        $byIp = array();
        $suspicious = array();
        foreach ($rows as $p) {
            $endpoint = preg_replace('/\?.*$/', '', $p['path']);
            $byEndpoint[$endpoint] = isset($byEndpoint[$endpoint]) ? $byEndpoint[$endpoint] + 1 : 1;
            $byStatus[$p['status']] = isset($byStatus[$p['status']]) ? $byStatus[$p['status']] + 1 : 1;
            $byIp[$p['ip']] = isset($byIp[$p['ip']]) ? $byIp[$p['ip']] + 1 : 1;

            // Anything probing the files that must never be served.
            if (isProtectedTarget($endpoint)) {
                $suspicious[] = $p;
            }
        }

        echo "By endpoint:\n";
        arsort($byEndpoint);
        foreach ($byEndpoint as $k => $v) {
            printf("  %-45s %d\n", substr($k, 0, 45), $v);
        }

        echo "\nBy status:\n";
        ksort($byStatus);
        foreach ($byStatus as $k => $v) {
            printf("  %-5s %d\n", $k, $v);
        }

        echo "\nTop clients:\n";
        arsort($byIp);
        $n = 0;
        foreach ($byIp as $k => $v) {
            printf("  %-40s %d\n", $k, $v);
            if (++$n >= 10) {
                break;
            }
        }

        $served = array();
        foreach ($suspicious as $p) {
            // 403 refused, 404 not there at all - both are correct outcomes.
            // Anything else means the file was handed over, in whole or part.
            if ($p['status'] !== 403 && $p['status'] !== 404) {
                $served[] = $p;
            }
        }

        if ($suspicious) {
            echo "\nRequests for protected files (" . count($suspicious) . "):\n";
            // Every request is listed. The cap only stops a flood of probes
            // from burying the verdict; it says so when it applies.
            if (count($suspicious) > 500) {
                echo "  (the first 500 are listed; the verdict below covers all " . count($suspicious) . ")\n";
            }
            foreach (array_slice($suspicious, 0, 500) as $p) {
                printf("  %-16s %s %s -> %d%s\n", $p['ip'], $p['method'], $p['path'],
                    $p['status'], ($p['status'] === 403 || $p['status'] === 404) ? '' : '   <<< SERVED');
            }
            if ($served) {
                echo "\n  INCIDENT: " . count($served) . " protected file(s) were served rather\n";
                echo "  than refused. Start incident-response.md at containment now.\n";
            } else {
                echo "\n  All refused (403) or absent (404). This is the expected result:\n";
                echo "  scanners probe for these constantly. Nothing to act on.\n";
            }
        } else {
            $served = array();
            echo "\nNo requests for protected files.\n";
        }

        reviewRefused($since);

        echo "\nReviewed on " . date('Y-m-d') . ". Record anything acted on in the repository.\n";

        // Non-zero so this can also run unattended as a guard.
        if ($served) {
            exit(2);
        }
        break;

    case 'status':
        $files = (array) glob($archiveDir . '/*.log');
        sort($files);
        printf("Archive directory: %s\n", $archiveDir);
        printf("Retention: %d months\n\n", RETENTION_MONTHS);
        if (!$files) {
            echo "No archives yet. Run: php log-archive.php archive\n";
            break;
        }
        $total = 0;
        foreach ($files as $f) {
            $lines = count(file($f));
            $total += $lines;
            printf("  %-12s %6d requests  %8d bytes\n", basename($f, '.log'), $lines, filesize($f));
        }
        printf("\n%d month(s) archived, %d requests total\n", count($files), $total);
        printf("Oldest: %s   Newest: %s\n", basename($files[0], '.log'), basename(end($files), '.log'));
        break;

    default:
        fwrite(STDERR, "Usage: php log-archive.php archive|review|status\n\n");
        fwrite(STDERR, "  archive           append new relay requests, prune past 12 months (run daily)\n");
        fwrite(STDERR, "  review [--days=N] summarise the window and flag probes for protected files\n");
        fwrite(STDERR, "  status            what is archived and how far back it goes\n");
        exit(1);
}
