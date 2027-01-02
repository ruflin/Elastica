<?php

declare(strict_types=1);

/*
 * Moves the changelog fragments in this directory into CHANGELOG.md.
 *
 *   php .changelog/release.php X.Y.Z    write the release section, delete the fragments
 *   php .changelog/release.php --check  only validate the fragments
 *
 * An optional second argument sets the project root (used by the tests).
 */

const HEADINGS = [
    'bc-break' => 'Backward Compatibility Breaks',
    'added' => 'Added',
    'changed' => 'Changed',
    'deprecated' => 'Deprecated',
    'removed' => 'Removed',
    'fixed' => 'Fixed',
    'security' => 'Security',
];

function fail(string ...$errors): never
{
    \fwrite(\STDERR, \implode("\n", $errors)."\n");

    exit(1);
}

$version = $argv[1] ?? '';
$root = $argv[2] ?? \dirname(__DIR__);
$check = '--check' === $version;

if (!$check && !\preg_match('/^\d+\.\d+\.\d+(-[0-9A-Za-z.-]+)?$/', $version)) {
    \fail('Usage: php .changelog/release.php X.Y.Z|--check');
}

// Read and validate the fragments. scandir() sorts them by name.
$fragments = [];
$files = [];
$errors = [];

foreach (\scandir($root.'/.changelog') ?: [] as $name) {
    if (\in_array($name, ['.', '..', '.DS_Store', 'README.md', 'release.php'], true)) {
        continue;
    }

    if (!\preg_match('/^[a-z0-9][a-z0-9-]*\.([a-z-]+)\.md$/', $name, $match) || !isset(HEADINGS[$match[1]])) {
        $errors[] = \sprintf('.changelog/%s: name must be <short-name>.<type>.md with one of the types %s', $name, \implode(', ', \array_keys(HEADINGS)));

        continue;
    }

    $path = $root.'/.changelog/'.$name;
    $content = \rtrim(\str_replace(["\r\n", "\r"], "\n", (string) \file_get_contents($path)));

    // Bullets, optionally continued on indented lines.
    if (!\preg_match('/\A\* \S.*(\n(\* |  +)\S.*)*\z/', $content)) {
        $errors[] = \sprintf('.changelog/%s: content must be a list of "* " entries without blank lines', $name);

        continue;
    }

    if (!$check) {
        foreach (\preg_split('/\n(?=\* )/', $content) ?: [] as $entry) {
            if (!\preg_match('~\]\(https://github\.com/ruflin/Elastica/(pull|issues)/\d+\)~', $entry)) {
                $errors[] = \sprintf('.changelog/%s: entry does not link its pull request or issue', $name);
            }
        }
    }

    $fragments[HEADINGS[$match[1]]][] = $content;
    $files[] = $path;
}

if ($errors) {
    \fail(...$errors);
}

$changelogFile = $root.'/CHANGELOG.md';
$changelog = \str_replace(["\r\n", "\r"], "\n", (string) \file_get_contents($changelogFile));

if (!$check && \str_contains($changelog, "\n## [{$version}]")) {
    \fail(\sprintf('CHANGELOG.md already has a section for %s', $version));
}

$pattern = '~^## \[Unreleased\]\((?<url>\S+/compare/)(?<previous>\S+?)\.\.\.(?<branch>\S+)\)\n(?<body>.*?)(?=^## \[|\z)~ms';

if (!\preg_match($pattern, $changelog, $unreleased, \PREG_OFFSET_CAPTURE)) {
    \fail('CHANGELOG.md has no [Unreleased] section with a compare link');
}

// Entries added directly to [Unreleased] come first, text above the first heading is dropped.
$sections = \array_fill_keys(HEADINGS, []);
$blocks = \preg_split('/^### /m', $unreleased['body'][0]) ?: [];

foreach (\array_slice($blocks, 1) as $block) {
    [$heading, $entries] = \explode("\n", $block, 2) + [1 => ''];
    $heading = \trim($heading);

    if (!isset($sections[$heading])) {
        \fail(\sprintf('CHANGELOG.md has an unknown heading "%s" under [Unreleased]', $heading));
    }

    if ('' !== \trim($entries)) {
        $trimmed = \trim($entries);

        if (!$check) {
            foreach (\preg_split('/\n(?=\* )/', $trimmed) ?: [] as $entry) {
                if (!\preg_match('~\]\(https://github\.com/ruflin/Elastica/(pull|issues)/\d+\)~', $entry)) {
                    $errors[] = \sprintf('CHANGELOG.md (%s): entry does not link its pull request or issue', $heading);
                }
            }
        }

        $sections[$heading][] = $trimmed;
    }
}

if ($errors) {
    \fail(...$errors);
}

if ($check) {
    exit(0);
}

$release = '';

foreach ($sections as $heading => $entries) {
    $entries = \array_merge($entries, $fragments[$heading] ?? []);

    if ($entries) {
        $release .= "### {$heading}\n".\implode("\n", $entries)."\n\n";
    }
}

if ('' === $release) {
    \fail('There are no changelog entries to release');
}

$url = $unreleased['url'][0];
$emptyHeadings = '';

foreach (HEADINGS as $heading) {
    $emptyHeadings .= "### {$heading}\n";
}

$new = "## [Unreleased]({$url}{$version}...{$unreleased['branch'][0]})\n\n"
    ."Unreleased changes may also be listed in [`.changelog/`](.changelog).\n\n"
    .$emptyHeadings."\n"
    ."## [{$version}]({$url}{$unreleased['previous'][0]}...{$version})\n\n"
    .$release;

$changelog = \substr_replace($changelog, $new, $unreleased[0][1], \strlen($unreleased[0][0]));

if (false === \file_put_contents($changelogFile, $changelog)) {
    \fail('Could not write CHANGELOG.md');
}

\array_map('unlink', $files);

echo \sprintf("Added %s to CHANGELOG.md and removed %d fragment(s)\n", $version, \count($files));
