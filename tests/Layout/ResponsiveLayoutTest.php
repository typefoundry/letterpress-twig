<?php

namespace Typefoundry\Letterpress\Twig\Tests\Layout;

use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Infrastructure\Testing\EmailAssertions;
use Typefoundry\Letterpress\RenderedEmail;
use Typefoundry\Letterpress\TemplateSyntax;
use Typefoundry\Letterpress\Twig\EmailRendererBuilder;

/**
 * The responsive layout through the whole pipeline: the rules for phones stay in <style> after the inlining,
 * the desktop and the clients without @media get the inlined hybrid layout.
 * The first run writes tests/Layout/snapshots/grid.html (skipped): check it in a browser and in mail clients.
 */
final class ResponsiveLayoutTest extends TestCase
{
    use EmailAssertions;

    private const TEMPLATE = <<<'TWIG'
        <Html>
        <Head>
            <Style>
                .page { padding: 32px; background-color: var(--color-surface); }
                .card { padding: 8px; }
                .copy { padding: 0 16px; }
                @media (max-width: 600px) {
                    .page { padding: 16px; }
                    .card { padding: 4px; }
                    .copy { padding: 16px 0; }
                }
            </Style>
        </Head>
        <Body>
            <Container class="page">
                {# 3 × 2 on the desktop, 2 × 3 on phones #}
                {% for row in [[1, 2, 3], [4, 5, 6]] %}
                    <Row>
                        {% for card in row %}
                            <Column class="card mobile:w-1/2"><Text>Card {{ card }}</Text></Column>
                        {% endfor %}
                    </Row>
                {% endfor %}
                {# The image on the right on the desktop, above the text on phones #}
                <Row reverse>
                    <Column class="w-[40%]"><Img src="https://example.com/image.png" alt="Image" width="200" fluid /></Column>
                    <Column class="w-[60%] copy"><Text>The text</Text></Column>
                </Row>
            </Container>
        </Body>
        </Html>
        TWIG;

    public function testGrid(): void
    {
        $email = $this->render();

        self::assertEmailHasNoErrors($email);
        // Phones: the rules stay in <style>, with !important over the inlined styles
        self::assertMatchesRegularExpression('/@media only screen and \(max-width: 600px\)\s*\{[^@]*\.lp-mw-50p\s*\{\s*width:\s*50%\s*!important/', $email->html);
        self::assertStringContainsString('.lp-eq-cell', $email->html);
        self::assertStringContainsString('.lp-mp-16-0-16-0', $email->html);
        // The columns with a width on phones: the hybrid layout inlined, for the desktop and the clients without @media
        self::assertSame(6, substr_count($email->html, 'class="lp-column lp-mw-50p"'));
        self::assertStringContainsString('max-width: 178px', $email->html);
        self::assertStringContainsString('dir="rtl"', $email->html);
        self::assertLessThan(strpos($email->html, 'The text'), strpos($email->html, 'image.png'));

        self::assertEmailMatchesSnapshot($email, __DIR__.'/snapshots/grid.html');
    }

    public function testRawIsKeptByteForByteAndTableIsCardsOnPhones(): void
    {
        $template = <<<'TWIG'
            <Html><Head /><Body><Container>
                <Raw><div   class="esp"  style="color:red">{{ name }}</div><!-- kept --></Raw>
                <Hidden>Hidden text</Hidden>
                <Table :head="['Item', 'Price']" :rows="[['A', '1']]" cards />
            </Container></Body></Html>
            TWIG;

        foreach ([true, false] as $minify) {
            $email = $this->render($template, $minify);

            // Not inlined, not minified, the comment kept; the data in it escaped as everywhere
            self::assertStringContainsString('<div   class="esp"  style="color:red">Ann &lt;b&gt;</div><!-- kept -->', $email->html);
            self::assertStringNotContainsString('lp-raw', $email->html);
            self::assertStringContainsString('Ann <b>', $email->text);
            self::assertStringNotContainsString('Hidden text', $email->text);
            self::assertMatchesRegularExpression('/@media[^@]*\.lp-table-label\s*\{\s*display:\s*inline !important/', $email->html);
        }
    }

    private function render(string $template = self::TEMPLATE, bool $minify = false): RenderedEmail
    {
        $directory = sys_get_temp_dir().'/letterpress-responsive-'.getmypid();
        if (!is_dir($directory)) {
            mkdir($directory);
        }
        // A file of its own for each template: Twig keeps the compiled class of a name for the whole process
        $name = 'grid-'.md5($template).'.html.twig';
        file_put_contents($directory.'/'.$name, $template);

        return EmailRendererBuilder::create()
            ->addTemplatePath($directory)
            ->setMinify($minify)
            ->enableTailwind()
            ->build()
            ->renderHtmlAndText($name, ['name' => 'Ann <b>'], TemplateSyntax::NONE);
    }
}
