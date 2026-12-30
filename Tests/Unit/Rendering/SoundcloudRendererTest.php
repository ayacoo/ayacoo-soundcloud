<?php

declare(strict_types=1);

namespace Ayacoo\AyacooSoundcloud\Tests\Unit\Rendering;

use Ayacoo\AyacooSoundcloud\Event\ModifySoundcloudOutputEvent;
use Ayacoo\AyacooSoundcloud\Helper\SoundcloudHelper;
use Ayacoo\AyacooSoundcloud\Rendering\SoundcloudRenderer;
use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\Rendering\FileRendererInterface;
use TYPO3\CMS\Extbase\Configuration\ConfigurationManager;
use TYPO3\CMS\Extbase\Configuration\ConfigurationManagerInterface;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class SoundcloudRendererTest extends UnitTestCase
{
    private SoundcloudRenderer $subject;

    protected bool $resetSingletonInstances = true;

    protected function setUp(): void
    {
        parent::setUp();

        $eventDispatcherMock = $this->getMockBuilder(EventDispatcherInterface::class)->getMock();

        $configurationManagerMock = $this->getMockBuilder(ConfigurationManager::class)
            ->onlyMethods(['getConfiguration'])
            ->disableOriginalConstructor()
            ->getMock();

        $this->subject = new SoundcloudRenderer($eventDispatcherMock, $configurationManagerMock);
    }

    /**
     * @test
     */
    public function hasFileRendererInterface(): void
    {
        self::assertInstanceOf(FileRendererInterface::class, $this->subject);
    }

    /**
     * @test
     */
    public function canRenderWithMatchingMimeTypeReturnsTrue(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['fal']['onlineMediaHelpers']['soundcloud'] = SoundcloudHelper::class;

        $fileResourceMock = $this->createMock(File::class);
        $fileResourceMock->expects(self::any())->method('getMimeType')->willReturn('audio/soundcloud');
        $fileResourceMock->expects(self::any())->method('getExtension')->willReturn('soundcloud');

        $result = $this->subject->canRender($fileResourceMock);
        self::assertTrue($result);
    }

    /**
     * @test
     */
    public function canRenderWithMatchingMimeTypeReturnsFalse(): void
    {
        $fileResourceMock = $this->createMock(File::class);
        $fileResourceMock->expects(self::any())->method('getMimeType')->willReturn('video/youtube');
        $fileResourceMock->expects(self::any())->method('getExtension')->willReturn('youtube');

        $result = $this->subject->canRender($fileResourceMock);
        self::assertFalse($result);
    }

    /**
     * @test
     * @dataProvider getPrivacySettingWithExistingConfigReturnsBooleanDataProvider
     */
    public function getPrivacySettingWithExistingConfigReturnsBoolean(array $pluginConfig, bool $expected)
    {
        $eventDispatcherMock = $this->getMockBuilder(EventDispatcherInterface::class)->getMock();

        $configurationManagerMock = $this->getMockBuilder(ConfigurationManager::class)
            ->onlyMethods(['getConfiguration'])
            ->disableOriginalConstructor()
            ->getMock();

        $configurationManagerMock
            ->expects(self::atLeastOnce())
            ->method('getConfiguration')
            ->with(ConfigurationManagerInterface::CONFIGURATION_TYPE_FULL_TYPOSCRIPT)
            ->willReturn($pluginConfig);

        $subject = new SoundcloudRenderer($eventDispatcherMock, $configurationManagerMock);

        $params = [];
        $methodName = 'getPrivacySetting';
        $result = $this->buildReflectionForProtectedFunction($methodName, $params, $subject);

        self::assertEquals($expected, $result);
    }

    public static function getPrivacySettingWithExistingConfigReturnsBooleanDataProvider(): array
    {
        return [
            'Privacy setting true' => [
                [
                    'plugin.' => [
                        'tx_ayacoosoundcloud.' => [
                            'settings.' => [
                                'privacy' => true,
                            ],
                        ],
                    ],
                ],
                true,
            ],
            'Privacy setting false' => [
                [
                    'plugin.' => [
                        'tx_ayacoosoundcloud.' => [
                            'settings.' => [
                                'privacy' => false,
                            ],
                        ],
                    ],
                ],
                false,
            ],
            'Privacy setting non-existing' => [
                [],
                false,
            ],
        ];
    }

    /**
     * @test
     */
    public function renderReturnsSoundcloudHtml(): void
    {
        $iframe = '<iframe src="https://www.soundcloud.com" />';

        $fileResourceMock = $this->createMock(File::class);
        $fileResourceMock->expects(self::any())->method('getMimeType')->willReturn('audio/soundcloud');
        $fileResourceMock->expects(self::any())->method('getExtension')->willReturn('soundcloud');
        $fileResourceMock->expects(self::any())->method('getProperty')->with('soundcloud_html')->willReturn($iframe);

        $event = new ModifySoundcloudOutputEvent($iframe);

        $eventDispatcherMock = $this->getMockBuilder(EventDispatcherInterface::class)->getMock();
        $eventDispatcherMock->expects(self::once())->method('dispatch')->with(self::anything())->willReturn($event);

        $configurationManagerMock = $this->getMockBuilder(ConfigurationManager::class)
            ->onlyMethods(['getConfiguration'])
            ->disableOriginalConstructor()
            ->getMock();

        $subject = new SoundcloudRenderer($eventDispatcherMock, $configurationManagerMock);

        $expected = $iframe;

        $result = $subject->render($fileResourceMock, 100, 100);
        self::assertSame($expected, $result);
    }

    /**
     * @test
     */
    public function renderWithPrivacyTrueReturnsModifiedSoundcloudHtml(): void
    {
        $iframe = '<iframe src="https://www.soundcloud.com" />';
        $expected = '<iframe data-name="iframe-soundcloud" data-src="https://www.soundcloud.com" />';

        $fileResourceMock = $this->createMock(File::class);
        $fileResourceMock->expects(self::any())->method('getMimeType')->willReturn('audio/soundcloud');
        $fileResourceMock->expects(self::any())->method('getExtension')->willReturn('soundcloud');
        $fileResourceMock->expects(self::any())->method('getProperty')->with('soundcloud_html')->willReturn($iframe);

        $event = new ModifySoundcloudOutputEvent($expected);
        $eventDispatcherMock = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcherMock->expects(self::once())->method('dispatch')->with($event)->willReturn($event);

        $configurationManagerMock = $this->getMockBuilder(ConfigurationManager::class)
            ->onlyMethods(['getConfiguration'])
            ->disableOriginalConstructor()
            ->getMock();

        $pluginConfig = [
            'plugin.' => [
                'tx_ayacoosoundcloud.' => [
                    'settings.' => [
                        'privacy' => true,
                    ],
                ],
            ],
        ];

        $configurationManagerMock
            ->expects(self::atLeastOnce())
            ->method('getConfiguration')
            ->with(ConfigurationManagerInterface::CONFIGURATION_TYPE_FULL_TYPOSCRIPT)
            ->willReturn($pluginConfig);

        $subject = new SoundcloudRenderer(
            $eventDispatcherMock,
            $configurationManagerMock
        );

        $result = $subject->render($fileResourceMock, 100, 100);
        self::assertSame($expected, $result);
    }

    /**
     * @test
     * @dataProvider sanitizeSoundcloudHtmlDataProvider
     */
    public function sanitizeSoundcloudHtmlOnlyKeepsSoundcloudIframes(string $html, bool $isAllowed): void
    {
        $result = $this->buildReflectionForProtectedFunction('sanitizeSoundcloudHtml', [$html], $this->subject);

        self::assertSame($isAllowed ? $html : '', $result);
    }

    public static function sanitizeSoundcloudHtmlDataProvider(): array
    {
        $src = 'src="https://w.soundcloud.com/player/?visual=true&url=https%3A%2F%2Fapi.soundcloud.com%2Ftracks%2F293"';
        return [
            'oEmbed response' => [
                '<iframe width="100%" height="400" scrolling="no" frameborder="no" allow="autoplay; encrypted-media" '
                . $src . '></iframe>',
                true,
            ],
            'Empty' => ['', true],
            'Script tag' => ['<script>alert(1)</script>', false],
            'Script after iframe' => ['<iframe ' . $src . '></iframe><script>alert(1)</script>', false],
            'Script inside iframe' => ['<iframe ' . $src . '><script>alert(1)</script></iframe>', false],
            'Event handler' => ['<iframe ' . $src . ' onload="alert(1)"></iframe>', false],
            'Event handler without space' => ['<iframe ' . $src . 'onload="alert(1)"></iframe>', false],
            'Event handler separated by slash' => ['<iframe/onload="alert(1)" ' . $src . '></iframe>', false],
            'srcdoc' => ['<iframe ' . $src . ' srcdoc="&lt;script&gt;alert(1)&lt;/script&gt;"></iframe>', false],
            'JavaScript URL' => ['<iframe src="javascript:alert(1)"></iframe>', false],
            'Foreign host' => ['<iframe src="https://example.com/soundcloud.com/"></iframe>', false],
            'Lookalike host' => ['<iframe src="https://evilsoundcloud.com/"></iframe>', false],
            'Host as prefix' => ['<iframe src="https://soundcloud.com.example.com/"></iframe>', false],
            'Host as user info' => ['<iframe src="https://soundcloud.com@example.com/"></iframe>', false],
            'Quote breakout via privacy replacement in title' => [
                '<iframe title="x src=" width="1 onload=alert(1) y" ' . $src . '></iframe>',
                false,
            ],
            'Whitespace in src' => ['<iframe src="https://soundcloud.com/? src=x"></iframe>', false],
            'Second foreign src' => ['<iframe src="https://example.com/" ' . $src . '></iframe>', false],
        ];
    }

    /**
     * @test
     */
    public function renderWithPrivacyOnlyReplacesSrcAttribute(): void
    {
        $fileResourceMock = $this->createMock(File::class);
        $fileResourceMock->method('getProperty')->with('soundcloud_html')->willReturn(
            '<iframe title="src onload" src="https://w.soundcloud.com/player/?a=src"></iframe>'
        );

        $eventDispatcherMock = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcherMock->method('dispatch')->willReturnArgument(0);

        $configurationManagerMock = $this->createMock(ConfigurationManager::class);
        $configurationManagerMock->method('getConfiguration')->willReturn(
            ['plugin.' => ['tx_ayacoosoundcloud.' => ['settings.' => ['privacy' => '1']]]]
        );

        $subject = new SoundcloudRenderer($eventDispatcherMock, $configurationManagerMock);

        self::assertSame(
            '<iframe title="src onload" data-name="iframe-soundcloud"'
            . ' data-src="https://w.soundcloud.com/player/?a=src"></iframe>',
            $subject->render($fileResourceMock, 100, 100)
        );
    }

    protected function buildReflectionForProtectedFunction(
        string $methodName,
        array $params,
        SoundcloudRenderer $subject
    ): mixed {
        $reflectionCalendar = new \ReflectionClass($subject);
        $method = $reflectionCalendar->getMethod($methodName);
        $method->setAccessible(true);
        return $method->invokeArgs($subject, $params);
    }
}
