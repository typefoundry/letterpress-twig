<?php

namespace Typefoundry\Letterpress\Twig\Tests\Twig;

use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Theme\Theme;
use Typefoundry\Letterpress\Twig\EmailRendererBuilder;
use Typefoundry\Letterpress\Utm\UtmTagger;

/**
 * <Button bulletproof>: Outlook for Windows gets a VML button, the others the HTML one.
 */
final class BulletproofButtonTest extends TestCase
{
    public function testTheVmlButtonOfOutlook(): void
    {
        $email = EmailRendererBuilder::create()->setTheme(new Theme(radius: 8))->build()->renderString(
            '<Html><Head><Style>.roomy { padding: 14px 28px; } .pill { border-radius: 9999px; border: 2px solid var(--color-primary); background-color: var(--color-surface); color: var(--color-primary); text-align: center; }</Style></Head><Body><Container>'
            .'<Button href="https://a.test/x" bulletproof class="roomy">Track</Button>'
            .'<Button href="https://a.test/y" bulletproof width="full" class="pill">Wide</Button>'
            .'<Button href="https://a.test/z">Plain</Button>'
            .'</Container></Body></Html>',
        );

        // The size: the padding and a line of the text; the width of the text and the padding; 8px of 47px
        self::assertStringContainsString('<!--[if mso]><table role="presentation" border="0" cellpadding="0" cellspacing="0" align="left"><tr><td><v:roundrect xmlns:v="urn:schemas-microsoft-com:vml" xmlns:w="urn:schemas-microsoft-com:office:word" href="https://a.test/x" style="height:47px;v-text-anchor:middle;width:106px;" arcsize="17%" stroke="f" fillcolor="#4f46e5"><w:anchorlock/><center style="color:#ffffff;font-family:Helvetica,sans-serif;font-size:16px;font-weight:bold;">Track</center></v:roundrect></td></tr></table><![endif]-->', $email->html);
        // The whole width, a pill, a border: with its line, a half of it outside the shape, 47px and 600px as the HTML button
        self::assertStringContainsString('style="height:45px;v-text-anchor:middle;width:598px;" arcsize="50%" strokecolor="#4f46e5" strokeweight="2px" fillcolor="#ffffff"', $email->html);
        self::assertStringContainsString('align="center"><tr><td><v:roundrect', $email->html);
        // The others get the HTML buttons; a plain one has no VML
        self::assertSame(2, substr_count($email->html, '<!--[if !mso]><!--><table'));
        self::assertSame(2, substr_count($email->html, '<v:roundrect'));
        // Once in the text version
        self::assertSame(1, substr_count($email->text, 'Track'));
    }

    public function testTheLinkOfTheVmlButtonGetsTheUtmParameters(): void
    {
        $html = (new UtmTagger(['utm_source' => 'mail']))->tag('<!--[if mso]><v:roundrect href="https://a.test/x" style=""></v:roundrect><![endif]--><a href="https://a.test/x">x</a>');

        self::assertSame(2, substr_count($html, 'https://a.test/x?utm_source=mail'));
    }
}
