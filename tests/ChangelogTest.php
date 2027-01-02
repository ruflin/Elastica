<?php

declare(strict_types=1);

namespace Elastica\Test;

use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the release script for the changelog fragments in `.changelog`.
 *
 * @internal
 */
#[Group('unit')]
class ChangelogTest extends Base
{
    private const LINK = '[#1](https://github.com/ruflin/Elastica/pull/1)';

    private const CHANGELOG = <<<'MD'
        # Changelog

        ## [Unreleased](https://github.com/ruflin/Elastica/compare/9.1.0...9.x)

        ### Backward Compatibility Breaks
        ### Added
        * Existing entry [#1](https://github.com/ruflin/Elastica/pull/1)
        ### Fixed

        ## [9.1.0](https://github.com/ruflin/Elastica/compare/9.0.0...9.1.0)

        ### Added
        * Old entry

        MD;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = \sys_get_temp_dir().'/elastica-changelog-'.\bin2hex(\random_bytes(8));
        \mkdir($this->root.'/.changelog', 0o777, true);
        \file_put_contents($this->root.'/CHANGELOG.md', self::CHANGELOG);
    }

    protected function tearDown(): void
    {
        \array_map('unlink', \glob($this->root.'/.changelog/*') ?: []);
        \rmdir($this->root.'/.changelog');
        \unlink($this->root.'/CHANGELOG.md');
        \rmdir($this->root);

        parent::tearDown();
    }

    public function testFragmentsInRepositoryAreValid(): void
    {
        [$exitCode, $output] = $this->runScript('--check', \dirname(__DIR__));

        $this->assertSame(0, $exitCode, $output);
    }

    public function testRelease(): void
    {
        $this->addFragment('README.md', 'Not a fragment');
        $this->addFragment('b.added.md', '* Entry B '.self::LINK."\n");
        $this->addFragment('a.added.md', '* Entry A '.self::LINK."\r\n* Second entry\r\n    continued ".self::LINK."\r\n");
        $this->addFragment('c.bc-break.md', '* Break '.self::LINK."\n");

        [$exitCode, $output] = $this->runScript('9.2.0');

        $this->assertSame(0, $exitCode, $output);

        $link = self::LINK;
        $expected = <<<MD
            # Changelog

            ## [Unreleased](https://github.com/ruflin/Elastica/compare/9.2.0...9.x)

            Unreleased changes may also be listed in [`.changelog/`](.changelog).

            ### Backward Compatibility Breaks
            ### Added
            ### Changed
            ### Deprecated
            ### Removed
            ### Fixed
            ### Security

            ## [9.2.0](https://github.com/ruflin/Elastica/compare/9.1.0...9.2.0)

            ### Backward Compatibility Breaks
            * Break {$link}

            ### Added
            * Existing entry {$link}
            * Entry A {$link}
            * Second entry
                continued {$link}
            * Entry B {$link}

            ## [9.1.0](https://github.com/ruflin/Elastica/compare/9.0.0...9.1.0)

            ### Added
            * Old entry

            MD;
        $this->assertSame($expected, \file_get_contents($this->root.'/CHANGELOG.md'));
        $this->assertSame([$this->root.'/.changelog/README.md'], \glob($this->root.'/.changelog/*'));

        // The next release starts from the section written by the first one and still merges direct CHANGELOG.md entries.
        $updatedChangelog = \str_replace(
            "### Fixed\n",
            "### Fixed\n* Direct entry {$link}\n",
            (string) \file_get_contents($this->root.'/CHANGELOG.md')
        );
        \file_put_contents($this->root.'/CHANGELOG.md', $updatedChangelog);
        $this->addFragment('d.fixed.md', '* Entry D '.self::LINK."\n");
        [$exitCode, $output] = $this->runScript('9.2.1');

        $this->assertSame(0, $exitCode, $output);
        $this->assertStringContainsString(
            "compare/9.2.0...9.2.1)\n\n### Fixed\n* Direct entry {$link}\n* Entry D {$link}\n\n## [9.2.0]",
            (string) \file_get_contents($this->root.'/CHANGELOG.md')
        );
    }

    public function testUnknownTypeIsRejected(): void
    {
        $this->addFragment('a.feature.md', '* Entry '.self::LINK);

        $this->assertScriptFails('--check', '.changelog/a.feature.md: name must be');
    }

    public function testInvalidContentIsRejected(): void
    {
        $this->addFragment('a.added.md', "### Added\n* Entry ".self::LINK);

        $this->assertScriptFails('--check', '.changelog/a.added.md: content must be');
    }

    public function testMissingLinkOnlyFailsTheRelease(): void
    {
        $this->addFragment('a.added.md', '* Entry');

        [$exitCode, $output] = $this->runScript('--check');
        $this->assertSame(0, $exitCode, $output);

        $this->assertScriptFails('9.2.0', '.changelog/a.added.md: entry does not link');
        $this->assertFileExists($this->root.'/.changelog/a.added.md');
    }

    public function testMissingLinkInChangelogFailsTheRelease(): void
    {
        $changelog = \str_replace(self::LINK, '', self::CHANGELOG);
        \file_put_contents($this->root.'/CHANGELOG.md', $changelog);
        $this->addFragment('a.added.md', '* Entry '.self::LINK);

        [$exitCode, $output] = $this->runScript('9.2.0');

        $this->assertSame(1, $exitCode, $output);
        $this->assertStringContainsString('CHANGELOG.md (Added): entry does not link', $output);
        $this->assertSame($changelog, \file_get_contents($this->root.'/CHANGELOG.md'));
        $this->assertFileExists($this->root.'/.changelog/a.added.md');
    }

    public function testExistingVersionIsRejected(): void
    {
        $this->assertScriptFails('9.1.0', 'already has a section for 9.1.0');
    }

    public function testPreReleaseVersionWithHyphenIsAccepted(): void
    {
        $this->addFragment('a.added.md', '* Entry '.self::LINK."\n");

        [$exitCode, $output] = $this->runScript('9.2.0-rc-1');

        $this->assertSame(0, $exitCode, $output);
        $this->assertStringContainsString('## [9.2.0-rc-1](https://github.com/ruflin/Elastica/compare/9.1.0...9.2.0-rc-1)', (string) \file_get_contents($this->root.'/CHANGELOG.md'));
    }

    public function testCrlfChangelogIsHandled(): void
    {
        \file_put_contents($this->root.'/CHANGELOG.md', \str_replace("\n", "\r\n", self::CHANGELOG));
        $this->addFragment('a.added.md', '* Entry '.self::LINK."\n");

        [$exitCode, $output] = $this->runScript('9.2.0');

        $this->assertSame(0, $exitCode, $output);
        $this->assertStringContainsString("## [9.2.0](https://github.com/ruflin/Elastica/compare/9.1.0...9.2.0)\n", (string) \file_get_contents($this->root.'/CHANGELOG.md'));
    }

    public function testCheckRejectsUnknownHeadingInChangelog(): void
    {
        $changelog = \str_replace('### Fixed', '### Unknown', self::CHANGELOG);
        \file_put_contents($this->root.'/CHANGELOG.md', $changelog);

        [$exitCode, $output] = $this->runScript('--check');

        $this->assertSame(1, $exitCode, $output);
        $this->assertStringContainsString('unknown heading "Unknown"', $output);
    }

    private function addFragment(string $name, string $content): void
    {
        \file_put_contents($this->root.'/.changelog/'.$name, $content);
    }

    private function assertScriptFails(string $argument, string $message): void
    {
        [$exitCode, $output] = $this->runScript($argument);

        $this->assertSame(1, $exitCode, $output);
        $this->assertStringContainsString($message, $output);
        $this->assertSame(self::CHANGELOG, \file_get_contents($this->root.'/CHANGELOG.md'));
    }

    /**
     * @return array{int, string}
     */
    private function runScript(string $argument, ?string $root = null): array
    {
        $command = \array_map('escapeshellarg', [\PHP_BINARY, \dirname(__DIR__).'/.changelog/release.php', $argument, $root ?? $this->root]);
        \exec(\implode(' ', $command).' 2>&1', $output, $exitCode);

        return [$exitCode, \implode("\n", $output)];
    }
}
