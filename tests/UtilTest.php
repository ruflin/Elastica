<?php

declare(strict_types=1);

namespace Elastica\Test;

use Elastica\Exception\InvalidException;
use Elastica\Test\Base as BaseTest;
use Elastica\Util;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * @internal
 */
class UtilTest extends BaseTest
{
    #[DataProvider('getIsDateMathEscapedPairs')]
    #[Group('unit')]
    public function testIsDateMathEscaped($requestUri, $expectedIsEscaped): void
    {
        $this->assertEquals($expectedIsEscaped, Util::isDateMathEscaped($requestUri));
    }

    public static function getIsDateMathEscapedPairs(): array
    {
        return [
            ['', false],
            ['', false],
            ['<log-{now/d}>/type/_search', false],
            ['<log-{now%2Fd}>/type/_search', true],
            ['<logstash-{now/d-2d}>,<logstash-{now/d-1d}>,<logstash-{now/d}>/_search', false],
            ['%3Clogstash-%7Bnow%2Fd-2d%7D%3E%2C%3Clogstash-%7Bnow%2Fd-1d%7D%3E%2C%3Clogstash-%7Bnow%2fd%7D%3E/_search', true],
            ['%3Clogstash-%7Bnow%2Fd-2d%7D%3E%2C%3Clogstash-%7Bnow%2Fd-1d%7D%3E%2C%3Clogstash-%7Bnow%2Fd%7D%3E/_search', true],
        ];
    }

    #[DataProvider('getEscapeDateMathPairs')]
    #[Group('unit')]
    public function testEscapeDateMath($requestUri, $expectedEscapedRequestUri): void
    {
        $this->assertEquals($expectedEscapedRequestUri, Util::escapeDateMath($requestUri));
    }

    public static function getEscapeDateMathPairs(): array
    {
        return [
            ['', ''],
            ['_bulk', '_bulk'],
            ['bulk', 'bulk'],
            ['index/type/id/_create', 'index/type/id/_create'],
            ['index/_warmer', 'index/_warmer'],
            ['index/type/id/_percolate/count', 'index/type/id/_percolate/count'],
            ['<logstash-{now/d}>/_search', '%3Clogstash-%7Bnow%2Fd%7D%3E/_search'],
            ['<log-{now/d}>,log-2011.12.01/log/_refresh', '%3Clog-%7Bnow%2Fd%7D%3E%2Clog-2011.12.01/log/_refresh'],
            [
                '<logstash-{now/d-2d}>,<logstash-{now/d-1d}>,<logstash-{now/d}>/_search',
                '%3Clogstash-%7Bnow%2Fd-2d%7D%3E%2C%3Clogstash-%7Bnow%2Fd-1d%7D%3E%2C%3Clogstash-%7Bnow%2Fd%7D%3E/_search',
            ],
            [
                '<elastic\\\\{ON\\\\}-{now/M}>', // <elastic\\{ON\\}-{now/M}>
                '%3Celastic\\\\{ON\\\\}-%7Bnow%2FM%7D%3E',
            ],
        ];
    }

    #[DataProvider('getEscapeTermPairs')]
    #[Group('unit')]
    public function testEscapeTerm($unescaped, $escaped): void
    {
        $this->assertEquals($escaped, Util::escapeTerm($unescaped));
    }

    public static function getEscapeTermPairs(): array
    {
        return [
            ['', ''],
            ['pragmatic banana', 'pragmatic banana'],
            ['oh yeah!', 'oh yeah\\!'],
            // Separate test below because phpunit seems to have some problems
            // array('\\+-&&||!(){}[]^"~*?:', '\\\\\\+\\-\\&&\\||\\!\\(\\)\\{\\}\\[\\]\\^\\"\\~\\*\\?\\:'),
            ['some signs, can stay.', 'some signs, can stay.'],
        ];
    }

    #[DataProvider('getReplaceBooleanWordsPairs')]
    #[Group('unit')]
    public function testReplaceBooleanWords($before, $after): void
    {
        $this->assertEquals($after, Util::replaceBooleanWords($before));
    }

    public static function getReplaceBooleanWordsPairs(): array
    {
        return [
            ['to be OR not to be', 'to be || not to be'],
            ['ORIGINAL GIFTS', 'ORIGINAL GIFTS'],
            ['Black AND White', 'Black && White'],
            ['TIMBERLAND Men`s', 'TIMBERLAND Men`s'],
            ['hello NOT kitty', 'hello !kitty'],
            ['SEND NOTIFICATION', 'SEND NOTIFICATION'],
        ];
    }

    #[Group('unit')]
    public function testEscapeTermSpecialCharacters(): void
    {
        $before = '\\+-&&||!(){}[]^"~*?:/<>';
        $after = '\\\\\\+\\-\\&&\\||\\!\\(\\)\\{\\}\\[\\]\\^\\"\\~\\*\\?\\:\\/';

        $this->assertEquals(Util::escapeTerm($before), $after);
    }

    #[Group('unit')]
    public function testToCamelCase(): void
    {
        $string = 'hello_world';
        $this->assertEquals('HelloWorld', Util::toCamelCase($string));

        $string = 'how_are_you_today';
        $this->assertEquals('HowAreYouToday', Util::toCamelCase($string));
    }

    #[Group('unit')]
    public function testToSnakeCase(): void
    {
        $this->assertSame('foo_bar', Util::toSnakeCase('fooBar'));
        $this->assertSame('hello_world', Util::toSnakeCase('HelloWorld'));
        $this->assertSame('how_are_you_today', Util::toSnakeCase('HowAreYouToday'));
    }

    #[Group('unit')]
    public function testConvertDateTimeObjectWithTimezone(): void
    {
        $dateTimeObject = new \DateTime();
        $timestamp = $dateTimeObject->getTimestamp();

        $convertedString = Util::convertDateTimeObject($dateTimeObject);

        $date = \date('Y-m-d\TH:i:sP', $timestamp);

        $this->assertEquals($convertedString, $date);
    }

    #[Group('unit')]
    public function testConvertDateTimeObjectWithoutTimezone(): void
    {
        $dateTimeObject = new \DateTime('2024-01-15 23:23:44', new \DateTimeZone('UTC'));

        $this->assertSame('2024-01-15T23:23:44Z', Util::convertDateTimeObject($dateTimeObject, false));
    }

    #[Group('unit')]
    public function testConvertDateTimeObjectWithoutTimezoneIsInUtc(): void
    {
        $dateTimeObject = new \DateTime('2024-01-16 00:23:44', new \DateTimeZone('Europe/Zurich'));

        $this->assertSame('2024-01-15T23:23:44Z', Util::convertDateTimeObject($dateTimeObject, false));
        $this->assertSame('2024-01-16T00:23:44+01:00', Util::convertDateTimeObject($dateTimeObject));
    }

    #[Group('unit')]
    public function testConvertDateTimeObjectWithImmutable(): void
    {
        $dateTimeObject = new \DateTimeImmutable();
        $timestamp = $dateTimeObject->getTimestamp();

        $convertedString = Util::convertDateTimeObject($dateTimeObject);

        $date = \date('Y-m-d\TH:i:sP', $timestamp);

        $this->assertEquals($convertedString, $date);
    }

    #[Group('unit')]
    public function testConvertDateWithInt(): void
    {
        $dateInt = 1705361024;

        $convertedString = Util::convertDate($dateInt);

        $this->assertSame('2024-01-15T23:23:44Z', $convertedString);
    }

    #[Group('unit')]
    public function testConvertDateWithString(): void
    {
        $dateString = 'Mon, 15 Jan 2024 23:23:44 GMT';

        $convertedString = Util::convertDate($dateString);

        $this->assertSame('2024-01-15T23:23:44Z', $convertedString);
    }

    #[Group('unit')]
    public function testConvertDateIsInUtcInAnyDefaultTimezone(): void
    {
        $timezone = \date_default_timezone_get();

        try {
            \date_default_timezone_set('America/New_York');

            $this->assertSame('2024-01-15T23:23:44Z', Util::convertDate(1705361024));
            $this->assertSame('2024-01-15T23:23:44Z', Util::convertDate('Mon, 15 Jan 2024 23:23:44 GMT'));
            $this->assertSame('2024-01-15T23:23:44Z', Util::convertDate('2024-01-15 18:23:44'));
        } finally {
            \date_default_timezone_set($timezone);
        }
    }

    #[Group('unit')]
    public function testConvertDateWithUnparseableStringThrows(): void
    {
        $this->expectException(InvalidException::class);
        $this->expectExceptionMessage('Unparseable date: "definitely not a date"');

        Util::convertDate('definitely not a date');
    }
}
