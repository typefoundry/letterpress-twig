<?php

namespace Typefoundry\Letterpress\Twig\Tests\Twig;

use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Css\HtmlMinifier;
use Typefoundry\Letterpress\Twig\EmailRendererBuilder;

/**
 * <Head> with <Style href="...">, <Style>...</Style> and <Meta>: the CSS and the <meta> of one e-mail.
 */
final class StyleTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/email-stylesheet-'.bin2hex(random_bytes(4));
        mkdir($this->directory.'/css', recursive: true);
        file_put_contents($this->directory.'/css/card.css', '.card { padding: 12px 16px; background-color: #eef2ff; } .title { font-size: 30px; color: #ff0000; } @media (max-width: 600px) { .card { padding: 8px 16px !important; } }');
        file_put_contents($this->directory.'/with.html.twig', '<Html><Head><Style href="css/card.css" /><Style href="css/card.css" /></Head><Body><Container><Section class="card"><Heading h1 class="title">T</Heading></Section></Container></Body></Html>');
        file_put_contents($this->directory.'/without.html.twig', '<Html><Head /><Body><Container><Section class="card"><Heading h1 class="title">T</Heading></Section></Container></Body></Html>');
        file_put_contents($this->directory.'/missing.html.twig', '<Html><Head><Style href="css/nope.css" /></Head><Body><Text>x</Text></Body></Html>');
    }

    protected function tearDown(): void
    {
        foreach (['css/card.css', 'with.html.twig', 'without.html.twig', 'missing.html.twig'] as $file) {
            @unlink($this->directory.'/'.$file);
        }
        @rmdir($this->directory.'/css');
        @rmdir($this->directory);
    }

    public function testTheStylesheetOfOneEmail(): void
    {
        $renderer = EmailRendererBuilder::create()->setMinify(new HtmlMinifier(compactAttributes: false))->addTemplatePath($this->directory)->build();

        $with = $renderer->renderHtmlAndText('with.html.twig', [], \Typefoundry\Letterpress\TemplateSyntax::NONE);
        // Its classes on a box are the props; the others inlined over the theme
        self::assertMatchesRegularExpression('/<td class="lp-section-cell lp-mp-8-16-8-16 card" bgcolor="#eef2ff" style="padding: 12px 16px 12px 16px; background-color: #eef2ff;"/', $with->html);
        self::assertMatchesRegularExpression('/<h1 class="lp-heading lp-h1 title" style="[^"]*font-size: 30px;[^"]*color: #ff0000;/', $with->html);
        self::assertSame(1, substr_count($with->html, '.card{padding:8px 16px !important}'));

        // Not of the next e-mail
        $without = $renderer->renderHtmlAndText('without.html.twig', [], \Typefoundry\Letterpress\TemplateSyntax::NONE);
        self::assertStringNotContainsString('#eef2ff', $without->html);
        self::assertStringNotContainsString('#ff0000', $without->html);
    }

    public function testTheCssWrittenInTheHeadAndTheMeta(): void
    {
        file_put_contents($this->directory.'/inline.html.twig', '<Html><Head title="Hi"><Meta name="x-campaign" content="welcome" /><Style>.note { padding: 12px; } .a > .b { color: #ff0000; }</Style></Head><Body><Container><Section class="note">x</Section></Container></Body></Html>');
        try {
            $rendered = EmailRendererBuilder::create()->setMinify(new HtmlMinifier(compactAttributes: false))->addTemplatePath($this->directory)->build()->renderHtmlAndText('inline.html.twig', [], \Typefoundry\Letterpress\TemplateSyntax::NONE);
        } finally {
            @unlink($this->directory.'/inline.html.twig');
        }

        self::assertStringContainsString('<title>Hi</title>', $rendered->html);
        self::assertStringContainsString('<meta name="x-campaign" content="welcome">', $rendered->html);
        // The CSS between the tags, its > of HTML too: the class of the box is its props
        self::assertMatchesRegularExpression('/<td class="lp-section-cell note" style="padding: 12px 12px 12px 12px;">/', $rendered->html);
        self::assertSame([], array_values(array_filter(array_map(static fn ($warning): string => $warning->message, $rendered->warnings), static fn (string $message): bool => str_contains($message, 'Meta') || str_contains($message, 'has no prop'))));
    }

    public function testHtmlWithoutHeadAddsIt(): void
    {
        file_put_contents($this->directory.'/subject.html.twig', '<Html lang="ru"><Body><Text>x</Text></Body></Html>');
        try {
            $html = EmailRendererBuilder::create()->setMinify(new HtmlMinifier(compactAttributes: false))->addTemplatePath($this->directory)->build()->render(new SubjectEmail());
        } finally {
            @unlink($this->directory.'/subject.html.twig');
        }

        self::assertMatchesRegularExpression('~<html[^>]*>\s*<head\b.*<title>The subject</title>.*</head>\s*<body~s', $html);
        self::assertSame(1, substr_count($html, '<head'));
    }

    public function testTheUnsubscribeUrlInAPropIsNotEscaped(): void
    {
        file_put_contents($this->directory.'/links.html.twig', '<Html><Body><Anchor :href="email_unsubscribe_url()">Unsubscribe</Anchor> <Anchor :href="email_substitution(\'Url\')">x</Anchor> <Anchor :href="url">y</Anchor></Body></Html>');
        try {
            $renderer = EmailRendererBuilder::create()->setMinify(new HtmlMinifier(compactAttributes: false))->addTemplatePath($this->directory)->build();
            $simple = $renderer->render('links.html.twig', ['url' => 'https://a.test/{{Evil}}'], \Typefoundry\Letterpress\TemplateSyntax::SIMPLE);
            $velocity = $renderer->render('links.html.twig', ['url' => 'https://a.test/'], \Typefoundry\Letterpress\TemplateSyntax::VELOCITY);
        } finally {
            @unlink($this->directory.'/links.html.twig');
        }

        self::assertStringContainsString('href="{{UnsubscribeUrl}}"', $simple);
        self::assertStringContainsString('href="{{Url}}"', $simple);
        // The data stays data
        self::assertStringNotContainsString('{{Evil}}', $simple);
        self::assertStringContainsString('href="${UnsubscribeUrl}"', $velocity);
    }

    public function testTheSubjectIsTheTitleOfTheHead(): void
    {
        file_put_contents($this->directory.'/subject.html.twig', '<Html><Head /><Body><Text>x</Text></Body></Html>');
        try {
            $html = EmailRendererBuilder::create()->setMinify(new HtmlMinifier(compactAttributes: false))->addTemplatePath($this->directory)->build()->render(new SubjectEmail());
        } finally {
            @unlink($this->directory.'/subject.html.twig');
        }

        self::assertStringContainsString('<title>The subject</title>', $html);
    }

    public function testAStylesheetThatIsNotFound(): void
    {
        $rendered = EmailRendererBuilder::create()->setMinify(new HtmlMinifier(compactAttributes: false))->addTemplatePath($this->directory)->build()->renderHtmlAndText('missing.html.twig', [], \Typefoundry\Letterpress\TemplateSyntax::NONE);

        self::assertContains('<Style href="css/nope.css"> is not found', array_map(static fn ($warning): string => $warning->message, $rendered->warnings));
    }
}

#[\Typefoundry\Letterpress\Email\AsEmail(template: 'subject.html.twig')]
final class SubjectEmail
{
    public function getSubject(): string
    {
        return 'The subject';
    }
}
