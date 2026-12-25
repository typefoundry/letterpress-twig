<?php

namespace Typefoundry\Letterpress\Twig\Tests\Twig;

use PHPUnit\Framework\TestCase;
use Twig\Loader\FilesystemLoader;
use Typefoundry\Letterpress\Email\EmailMetadata;
use Typefoundry\Letterpress\Email\EmailPreview;
use Typefoundry\Letterpress\Email\TemplateEmail;
use Typefoundry\Letterpress\Twig\TemplateEmailFinder;

/**
 * The e-mails among the templates, by their syntax, wherever they are.
 */
final class TemplateEmailFinderTest extends TestCase
{
    private string $root;

    /** @var array<string, string> */
    private const FILES = [
        'base.html.twig' => '<!doctype html><html>{% block body %}{% endblock %}</html>',
        'promo/sale.html.twig' => '{# <Html> in a comment is not it #}<Html><Head><Style href="a.css" /></Head><Body>{{ name }}</Body></Html>',
        'promo/sale.preview.json' => '{"name": "Ann", "subject": "The sale"}',
        'shop/deep/notice.html.twig' => '<twig:Layout :title="this.subject">Hi</twig:Layout>',
        'shop/page.html.twig' => '<Card>not an e-mail: Card is no e-mail</Card>',
        'components/Layout.html.twig' => '<Html><Head /><Body>{{ block("content") }}</Body></Html>',
        'components/Card.html.twig' => '<Section>{{ block("content") }}</Section>',
        'emails/of-a-class.html.twig' => '<Html><Head /><Body>x</Body></Html>',
    ];

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/template-emails-'.bin2hex(random_bytes(4));
        foreach (self::FILES as $file => $source) {
            @mkdir(\dirname($this->root.'/'.$file), recursive: true);
            file_put_contents($this->root.'/'.$file, $source);
        }
    }

    protected function tearDown(): void
    {
        foreach (array_keys(self::FILES) as $file) {
            @unlink($this->root.'/'.$file);
        }
        foreach (['promo', 'shop/deep', 'shop', 'components', 'emails', ''] as $directory) {
            @rmdir(rtrim($this->root.'/'.$directory, '/'));
        }
    }

    public function testTheEmailsByTheirSyntax(): void
    {
        $finder = new TemplateEmailFinder(new FilesystemLoader($this->root), 'components', [OfAClassEmail::class]);

        // <Html>, or a component that renders it; not the plain pages, the components, the templates of the classes
        self::assertSame(['template:promo/sale.html.twig', 'template:shop/deep/notice.html.twig'], $finder->ids());
    }

    public function testATemplateAloneIsAnEmail(): void
    {
        (new TemplateEmailFinder(new FilesystemLoader($this->root)))->ids();
        $id = TemplateEmail::id('promo/sale.html.twig');

        self::assertTrue(EmailPreview::has($id));
        $email = EmailPreview::create($id);
        self::assertInstanceOf(TemplateEmail::class, $email);
        // The data of the file next to it, "this" of the template
        self::assertSame(['name' => 'Ann', 'subject' => 'The sale', 'this' => $email], EmailMetadata::variables($email));
        self::assertSame('The sale', $email->getSubject());
        self::assertSame('promo/sale.html.twig', EmailMetadata::of($email)->template);
        self::assertSame('promo', EmailMetadata::ofClass($id)->folder());
        // Without data: the name of the template is the subject
        self::assertSame('Notice', EmailPreview::create(TemplateEmail::id('shop/deep/notice.html.twig'))->getSubject());
    }
}

#[\Typefoundry\Letterpress\Email\AsEmail(template: 'emails/of-a-class.html.twig')]
final class OfAClassEmail
{
}
