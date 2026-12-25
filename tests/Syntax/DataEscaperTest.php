<?php

namespace Typefoundry\Letterpress\Twig\Tests\Syntax;

use PHPUnit\Framework\TestCase;
use Twig\Loader\ArrayLoader;
use Typefoundry\Letterpress\Component\ComponentContextFactory;
use Typefoundry\Letterpress\Component\ComponentRegistry;
use Typefoundry\Letterpress\Syntax\DataEscaper;
use Typefoundry\Letterpress\TemplateSyntax;
use Typefoundry\Letterpress\Twig\EmailComponentExtension;
use Typefoundry\Letterpress\Twig\EmailEnvironmentFactory;

final class DataEscaperTest extends TestCase
{
    public function testNothingOutsideRender(): void
    {
        self::assertSame('{{x}} $y', (new DataEscaper())->neutralize('{{x}} $y'));
    }

    public function testSyntaxes(): void
    {
        $escaper = new DataEscaper();

        $escaper->begin(TemplateSyntax::SIMPLE);
        self::assertSame("\u{E07B}\u{E07B}x}} \$y #z", $escaper->neutralize('{{x}} $y #z'));
        $escaper->end();

        $escaper->begin(TemplateSyntax::VELOCITY);
        self::assertSame("{{x}} \u{E024}y \u{E023}z", $escaper->neutralize('{{x}} $y #z'));
        $escaper->end();

        $escaper->begin(TemplateSyntax::MAILCHIMP);
        self::assertSame("{{x}} \u{E02A}|Y|\u{E02A}", $escaper->neutralize('{{x}} *|Y|*'));
        $escaper->end();

        $escaper->begin(TemplateSyntax::HANDLEBARS);
        self::assertSame("\u{E07B}\u{E07B}x}} 50%", $escaper->neutralize('{{x}} 50%'));
        $escaper->end();

        $escaper->begin(TemplateSyntax::NONE);
        self::assertSame('{{x}} $y #z', $escaper->neutralize('{{x}} $y #z'));
        $escaper->end();
    }

    public function testTrustedStringsAndConcat(): void
    {
        $escaper = new DataEscaper();
        $escaper->begin(TemplateSyntax::SIMPLE);

        $template = $escaper->trust('{{TrackingUrl}}');
        self::assertSame('{{TrackingUrl}}', $escaper->neutralize($template));

        $joined = $escaper->concat($escaper->trust('?n={{Name}}&q='), '{{data}}');
        self::assertSame("?n={{Name}}&q=\u{E07B}\u{E07B}data}}", $joined);
        // The result is trusted: not escaped again when printed
        self::assertSame($joined, $escaper->neutralize($joined));

        $escaper->end();
        // Trusted strings are of one render only
        $escaper->begin(TemplateSyntax::SIMPLE);
        self::assertSame("\u{E07B}\u{E07B}TrackingUrl}}", $escaper->neutralize('{{TrackingUrl}}'));
        $escaper->end();
    }

    public function testMarkersToHtmlAndText(): void
    {
        $html = "<a href=\"https://a.test/%EE%81%BB\">\u{E07B}\u{E024}\u{E023}</a>";

        self::assertSame('<a href="https://a.test/%7B">&#123;&#36;&#35;</a>', DataEscaper::markersToHtml($html));
        self::assertSame("{\u{200B}{\u{200B}x}}", DataEscaper::markersToText("\u{E07B}\u{E07B}x}}"));
    }

    public function testTwigOutputIsEscaped(): void
    {
        $twig = EmailEnvironmentFactory::create(
            new ArrayLoader([
                'components/Anchor.html.twig' => '{% props href %}<a href="{{ href }}" {{ attributes }}>{% block content %}{% endblock %}</a>',
                'email.html.twig' => '{{ name }} [[Name]] <Anchor href="[[Url]]" :data-name="name">{{ name }}</Anchor>',
            ]),
            new ComponentContextFactory(new ComponentRegistry()),
        );
        $escaper = $twig->getExtension(EmailComponentExtension::class)->getDataEscaper();

        $escaper->begin(TemplateSyntax::SIMPLE);
        $html = $twig->render('email.html.twig', ['name' => '<b>{{x}}</b>']);
        $escaper->end();

        $data = "&lt;b&gt;\u{E07B}\u{E07B}x}}&lt;/b&gt;";
        self::assertSame(
            $data.' {{Name}} <a href="{{Url}}" data-name="'.$data.'">'.$data.'</a>',
            $html,
        );
    }
}
