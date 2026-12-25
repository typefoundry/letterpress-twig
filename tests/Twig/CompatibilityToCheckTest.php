<?php

namespace Typefoundry\Letterpress\Twig\Tests\Twig;

use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Inspection\Compatibility\CompatibilityChecker;
use Typefoundry\Letterpress\Inspection\Compatibility\CompatibilityIssue;
use Typefoundry\Letterpress\Theme\Theme;
use Typefoundry\Letterpress\Twig\EmailRendererBuilder;

/**
 * The preview shows what the author of the e-mail can change, apart from what Letterpress writes itself.
 */
final class CompatibilityToCheckTest extends TestCase
{
    public function testTheBuiltInComponentsHaveNothingToCheck(): void
    {
        self::assertSame([], $this->toCheck(<<<'TWIG'
            <Preview>Next to the subject</Preview>
            <Container class="sheet">
                <Section><Heading h1>Hello</Heading><Text>Text <Anchor href="https://a.test">link</Anchor> <Code>x</Code></Text></Section>
                <Row><Column>a</Column><Column>b</Column></Row>
                <Row reverse noequal><Column>a</Column><Column>b</Column></Row>
                <Row nostack divider><Column>a</Column><Column>b</Column></Row>
                <Background image="https://a.test/a.png"><Text>Over</Text></Background>
                <Img src="https://a.test/a.png" dark:src="https://a.test/b.png" alt="A" width="100" fluid />
                <Button href="https://a.test" bulletproof>Buy</Button>
                <Table :head="['A', 'B']" :rows="[['1', '2']]" cards striped bordered />
                <Code language="php">echo 1;</Code>
                <Hr /><DarkOnly>d</DarkOnly><LightOnly>l</LightOnly><MobileOnly>m</MobileOnly><DesktopOnly>d</DesktopOnly><Hidden>h</Hidden>
            </Container>
            TWIG));
    }

    public function testTheCodeOfTheAuthorIsToCheck(): void
    {
        self::assertContains('css-display-flex', $this->toCheck('<div style="display: flex; gap: 8px">x</div>'));
        self::assertContains('html-svg', $this->toCheck('<svg width="4" height="4"></svg>'));
    }

    /**
     * @return list<string>
     */
    private function toCheck(string $body): array
    {
        $html = EmailRendererBuilder::create()->setTheme(new Theme(darkColors: ['background' => '#000000']))->build()
            ->renderString('<Html><Head><Style>.sheet { gap: 16px; padding: 24px; border-radius: 8px; }</Style></Head><Body>'.$body.'</Body></Html>')->html;

        return array_values(array_map(
            static fn (CompatibilityIssue $issue): string => $issue->slug,
            array_filter((new CompatibilityChecker())->check($html), static fn (CompatibilityIssue $issue): bool => $issue->isToCheck()),
        ));
    }
}
