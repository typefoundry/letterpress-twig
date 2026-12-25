<?php

namespace Typefoundry\Letterpress\Twig\Tests\Ide;

use PHPUnit\Framework\TestCase;
use Twig\Loader\FilesystemLoader;
use Typefoundry\Letterpress\Component\BuiltinComponents;
use Typefoundry\Letterpress\Component\ComponentContextFactory;
use Typefoundry\Letterpress\Component\ComponentRegistry;
use Typefoundry\Letterpress\Twig\BuiltinTemplates;
use Typefoundry\Letterpress\Twig\Ide\WebTypesGenerator;
use Typefoundry\Letterpress\Twig\TwigTemplateExists;

final class WebTypesGeneratorTest extends TestCase
{
    public function testElements(): void
    {
        $templates = \dirname(__DIR__).'/Profile/templates';
        $loader = new FilesystemLoader([$templates]);
        $registry = new ComponentRegistry([], 'components', BuiltinTemplates::templates(), new TwigTemplateExists($loader), BuiltinComponents::classes());

        $generator = new WebTypesGenerator($registry, new ComponentContextFactory($registry), $loader, ['twig', 'mail']);
        $webTypes = $generator->generate($templates);

        // The tags without a prefix: a framework of the .twig files with case-sensitive names, <Button> is not <button>
        $bare = $generator->generateBare($templates);
        self::assertSame(['/html/elements' => 'as-is'], $bare['framework-config']['canonical-names']);
        self::assertSame(['twig'], $bare['framework-config']['enable-when']['file-extensions']);
        $bareNames = array_column($bare['contributions']['html']['elements'], 'name');
        self::assertContains('Button', $bareNames);
        self::assertContains('Badge', $bareNames);
        // The built-in components, Badge and <Slot>
        self::assertCount(\count(BuiltinComponents::names()) + 2, $bareNames);
        self::assertContains('Slot', $bareNames);

        $elements = [];
        foreach ($webTypes['contributions']['html']['elements'] as $element) {
            $elements[$element['name']] = $element;
        }

        // Each component with each prefix: the built-in ones and the anonymous templates
        self::assertArrayHasKey('twig:Button', $elements);
        self::assertArrayHasKey('mail:Button', $elements);
        self::assertArrayHasKey('twig:Badge', $elements);
        // The built-in components, Badge and <Slot>
        self::assertCount(2 * (\count(BuiltinComponents::names()) + 2), $elements);

        // The grid of 12 is gone (the widths are CSS); the look (padding, gap, height, width, dark:background) is CSS
        $section = array_column($elements['twig:Section']['attributes'], 'name');
        $row = array_column($elements['twig:Row']['attributes'], 'name');
        // A flag on by default is completed as it is written: nostack; one off by default has no such name
        self::assertContains('nostack', $row);
        self::assertContains('noequal', $row);
        self::assertNotContains('noreverse', $row);
        // Set by the template engine, not in the template
        self::assertSame([], array_intersect(['widths', 'offsets', 'mobile:widths'], $row));
        self::assertContains('widths', array_column($elements['twig:Table']['attributes'], 'name'));
        self::assertContains('nolines', array_column($elements['twig:Table']['attributes'], 'name'));
        self::assertNotContains('mobile:columns', $row);
        self::assertNotContains('mobile:span', $row);
        self::assertNotContains('span', array_column($elements['twig:Column']['attributes'], 'name'));
        self::assertNotContains('mobile:width', array_column($elements['twig:Column']['attributes'], 'name'));
        self::assertNotContains('mobile:gap', $section);
        self::assertNotContains('height', $section);
        self::assertNotContains('mobile:padding', $section);
        self::assertNotContains('dark:background', $section);
        self::assertContains('defaults', $section);
        self::assertNotContains('mobileGap', $section);
        self::assertNotContains('cellClass', $section);
        self::assertContains('dark:src', array_column($elements['twig:Img']['attributes'], 'name'));

        // The description: the comment of the class of a component written in PHP, then the class
        $button = $elements['twig:Button'];
        self::assertStringStartsWith('`<Button href="..."', $button['description']);
        self::assertStringNotContainsString('background="', $button['description']);
        self::assertStringNotContainsString('**Template:**', $button['description']);
        self::assertStringContainsString('**Class:** `Typefoundry\\Letterpress\\Components\\Main\\Button`', $button['description']);
        // A built-in component: the tag leads to its class
        self::assertStringEndsWith('src/Components/Main/Button.php', $button['source']['file']);

        // The props of {% props label %}: as a string and as a Twig expression
        $badge = $elements['twig:Badge'];
        self::assertSame('./components/Badge.html.twig', $badge['source']['file']);
        // and defaults="..." for the components inside, as every component
        self::assertSame(['label', ':label', 'defaults', ':defaults'], array_column($badge['attributes'], 'name'));
        self::assertTrue($badge['attributes'][0]['required']);

        $html = array_column($elements['twig:Html']['attributes'], null, 'name');
        self::assertSame("Default: `'en'`.", substr($html['lang']['description'], -16));

        // With the project of the IDE: the class and the template are links that open them there, at the line
        $buttonFile = (string) realpath($button['source']['file']);
        $package = substr($buttonFile, 0, (int) strpos($buttonFile, '/src/Components/'));
        $line = substr_count((string) file_get_contents($buttonFile), "\n", 0, $button['source']['offset']);
        $linked = array_column($generator->generateBare($package, ideProject: 'my app')['contributions']['html']['elements'], 'description', 'name');
        self::assertStringContainsString('**Class:** [`Typefoundry\\Letterpress\\Components\\Main\\Button`](jetbrains://php-storm/navigate/reference?project=my%20app&path=src/Components/Main/Button.php:'.$line.')', $linked['Button']);

        $linked = array_column($generator->generateBare($templates, ideProject: 'app')['contributions']['html']['elements'], 'description', 'name');
        self::assertStringContainsString('([`./components/Badge.html.twig`](jetbrains://php-storm/navigate/reference?project=app&path=components/Badge.html.twig:0))', $linked['Badge']);
        // A file outside the project: no link
        self::assertStringContainsString('**Class:** `Typefoundry\\Letterpress\\Components\\Main\\Button`', $linked['Button']);

        // A path repository of Composer beside the project: through its link in vendor/
        $project = sys_get_temp_dir().'/letterpress-project-'.bin2hex(random_bytes(4));
        mkdir($project.'/vendor/typefoundry', recursive: true);
        symlink($package, $project.'/vendor/typefoundry/letterpress');
        try {
            $linked = array_column($generator->generateBare($project, ideProject: 'app')['contributions']['html']['elements'], null, 'name');
        } finally {
            unlink($project.'/vendor/typefoundry/letterpress');
            rmdir($project.'/vendor/typefoundry');
            rmdir($project.'/vendor');
            rmdir($project);
        }
        self::assertSame('./vendor/typefoundry/letterpress/src/Components/Main/Button.php', $linked['Button']['source']['file']);
        self::assertStringContainsString('&path=vendor/typefoundry/letterpress/src/Components/Main/Button.php:'.$line.')', $linked['Button']['description']);
    }
}
