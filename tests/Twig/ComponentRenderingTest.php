<?php

namespace Typefoundry\Letterpress\Twig\Tests\Twig;

use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Error\RuntimeError;
use Twig\Loader\ArrayLoader;
use Typefoundry\Letterpress\Component\AsEmailComponent;
use Typefoundry\Letterpress\Component\ComponentContextFactory;
use Typefoundry\Letterpress\Component\ComponentRegistry;
use Typefoundry\Letterpress\Twig\EmailComponentExtension;
use Typefoundry\Letterpress\Twig\EmailEnvironmentFactory;

final class ComponentRenderingTest extends TestCase
{
    public function testAnonymousComponentWithProps(): void
    {
        $twig = $this->twig([
            'components/Button.html.twig' => "{% props href, size = 'md' %}"
                ."<a {{ attributes.defaults({class: 'button button-' ~ size}) }} href=\"{{ href }}\">"
                .'{% block content %}{% endblock %}</a>',
            'email.html.twig' => '<Button :href="url" class="green" data-id="7">Go {{ name }}</Button>',
        ]);

        self::assertSame(
            '<a class="button button-md green" data-id="7" href="https://a.test/?x=1&amp;y=2">Go Ann &lt;b&gt;</a>',
            $twig->render('email.html.twig', ['url' => 'https://a.test/?x=1&y=2', 'name' => 'Ann <b>']),
        );
    }

    public function testRequiredProp(): void
    {
        $twig = $this->twig([
            'components/Button.html.twig' => '{% props href %}<a href="{{ href }}"></a>',
            'email.html.twig' => '<Button />',
        ]);

        $this->expectException(RuntimeError::class);
        $this->expectExceptionMessage('requires the "href" prop');

        $twig->render('email.html.twig');
    }

    public function testOuterVariableIsNotProp(): void
    {
        $twig = $this->twig([
            'components/Badge.html.twig' => "{% props label, tone = 'neutral' %}<b>{{ tone }} {{ label }}</b>",
            'email.html.twig' => '<Badge label="New" />',
        ]);

        // "tone" of the outer template is not the prop: the default is taken
        self::assertSame('<b>neutral New</b>', $twig->render('email.html.twig', ['tone' => 'loud']));

        // and "label" of the outer template does not make the required prop given
        $this->expectException(RuntimeError::class);
        $this->expectExceptionMessage('requires the "label" prop');
        $twig->createTemplate('<Badge />')->render(['label' => 'outer']);
    }

    public function testNamedBlocksAndNesting(): void
    {
        $twig = $this->twig([
            'components/Card.html.twig' => '<table>{% block content %}{% endblock %}'
                .'<tfoot>{% block footer %}default{% endblock %}</tfoot></table>',
            'components/Text.html.twig' => '<p>{% block content %}{% endblock %}</p>',
            'email.html.twig' => '<Card><Text>Hi {{ name }}</Text>'
                .'<twig:block name="footer">Bye {{ name }}</twig:block></Card>'
                .'<Card />',
        ]);

        self::assertSame(
            '<table><p>Hi Ann</p><tfoot>Bye Ann</tfoot></table><table><tfoot>default</tfoot></table>',
            $twig->render('email.html.twig', ['name' => 'Ann']),
        );
    }

    public function testComponentWithClass(): void
    {
        $twig = $this->twig(
            [
                'email/greeting.html.twig' => '<p {{ attributes }}>{{ this.greeting }}, {{ name }}!</p>',
                'email.html.twig' => '<Greeting name="Ann" lang="ru" data-test="greeting" />',
            ],
            [GreetingComponent::class],
        );

        self::assertSame('<p data-test="greeting">Привет, Ann!</p>', $twig->render('email.html.twig'));
    }

    public function testMistakesInPropsOfComponentWithClass(): void
    {
        $twig = $this->twig(
            [
                'email/greeting.html.twig' => '<p {{ attributes }}>{{ this.greeting }}, {{ name }}{{ this.loud ? "!" : "." }}</p>',
                'email.html.twig' => '<Greeting name="Ann" loud="no" nmae="Bob" class="x" />',
            ],
            [GreetingComponent::class],
        );

        self::assertSame('<p nmae="Bob" class="x">Hello, Ann.</p>', $twig->render('email.html.twig'));
        $messages = array_map(
            static fn ($warning): string => $warning->message.'. '.$warning->hint,
            $twig->getExtension(EmailComponentExtension::class)->getWarnings()->flush(),
        );
        self::assertCount(2, $messages);
        self::assertStringContainsString('<Greeting loud="no">: "no" is a string', $messages[0]);
        self::assertStringContainsString('<Greeting> has no prop "nmae": it is put into the HTML as an attribute. Did you mean name?', $messages[1]);
    }

    public function testLoopInBodyOfComponent(): void
    {
        $twig = $this->twig([
            'components/Item.html.twig' => '<p>{% block content %}{% endblock %}</p>',
            'email.html.twig' => '{% for item in ["a", "b"] %}<Item>{{ loop.index }}. {{ item }}</Item>{% endfor %}',
        ]);

        self::assertSame('<p>1. a</p><p>2. b</p>', $twig->render('email.html.twig'));
    }

    public function testOuterThisInBodyOfComponent(): void
    {
        $twig = $this->twig(
            [
                'components/Box.html.twig' => '<div>{% block content %}{% endblock %}</div>',
                // "this" of Greeting inside the body of the anonymous Box, outerScope in the body of Greeting
                'email/greeting.html.twig' => '{% set body %}{% block content %}{% endblock %}{% endset %}'
                    .'<Box>{{ this.greeting }}, {{ name }}{{ body }}</Box>',
                'email.html.twig' => '{% set who = "outer" %}<Greeting name="Ann" />'
                    .'<Greeting name="Bob">{{ outerScope.who }}</Greeting>',
            ],
            [GreetingComponent::class],
        );

        self::assertSame('<div>Hello, Ann</div><div>Hello, Bobouter</div>', $twig->render('email.html.twig'));
    }

    public function testSubstitutionAliases(): void
    {
        $twig = $this->twig([
            'components/Button.html.twig' => '{% props href %}<a href="{{ href }}">{% block content %}{% endblock %}</a>',
            'email.html.twig' => '<Button href="[[TrackUrl]]">[[Name|[[Fallback]]]]</Button>'
                .'[% if vip %]{{ text }}[% endif %]',
        ]);

        self::assertSame(
            '<a href="{{TrackUrl}}">{{Name|{{Fallback}}}}</a>{% if vip %}VIP{% endif %}',
            $twig->render('email.html.twig', ['text' => 'VIP']),
        );
    }

    /**
     * @param array<string, string> $templates
     * @param list<class-string>    $components
     */
    private function twig(array $templates, array $components = []): Environment
    {
        $registry = new ComponentRegistry();
        foreach ($components as $component) {
            $registry->addClass($component);
        }

        return EmailEnvironmentFactory::create(new ArrayLoader($templates), new ComponentContextFactory($registry));
    }
}

#[AsEmailComponent(name: 'Greeting', template: 'email/greeting.html.twig')]
final class GreetingComponent
{
    public string $name = '';
    public string $greeting = '';
    public bool $loud = true;

    public function mount(string $lang = 'en'): void
    {
        $this->greeting = 'ru' === $lang ? 'Привет' : 'Hello';
    }
}
