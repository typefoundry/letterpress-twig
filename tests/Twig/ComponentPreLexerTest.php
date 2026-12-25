<?php

namespace Typefoundry\Letterpress\Twig\Tests\Twig;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Twig\Error\SyntaxError;
use Typefoundry\Letterpress\Twig\ComponentPreLexer;
use Typefoundry\Letterpress\Twig\SubstitutionAliases;

final class ComponentPreLexerTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideTemplates(): iterable
    {
        yield 'self-closing without props' => [
            '<twig:Divider />',
            "{% email_component 'Divider' %}{% end_email_component %}",
        ];

        yield 'static, dynamic and boolean props' => [
            '<twig:Button href="https://a.test" :id="order.id" disabled />',
            "{% email_component 'Button' with { 'href': email_trust('https://a.test'), 'id': (order.id), 'disabled': true } %}"
            .'{% end_email_component %}',
        ];

        yield 'twig inside a static prop' => [
            '<twig:Button href="https://a.test/{{ id }}?a=1" />',
            "{% email_component 'Button' with { 'href': email_concat(email_trust('https://a.test/'), (id), email_trust('?a=1')) } %}"
            .'{% end_email_component %}',
        ];

        yield 'a comment between the props' => [
            '<Button {# not a prop, "quoted" > #} href="a"{# x #} disabled{# y #} />',
            "{% email_component 'Button' with { 'href': email_trust('a'), 'disabled': true } %}{% end_email_component %}",
        ];

        yield 'spread props, in their order' => [
            '<Button width="full" {{ ...link }} {{ ...{a: {b: "}}"}} }} disabled />',
            "{% email_component 'Button' with { 'width': email_trust('full'), ...(link), ...({a: {b: \"}}\"}}), 'disabled': true } %}"
            .'{% end_email_component %}',
        ];

        yield 'the columns of a row with a spread are counted when it is rendered' => [
            '<Row {{ ...r }}><Column /></Row>',
            "{% email_component 'Row' with { ...(r) } %}{% block content %}{% email_component 'Column' %}{% end_email_component %}"
            .'{% endblock %}{% end_email_component %}',
        ];

        yield 'quotes and backslashes are escaped' => [
            "<twig:Text title=\"it's a\\b\" />",
            "{% email_component 'Text' with { 'title': email_trust('it\\'s a\\\\b') } %}{% end_email_component %}",
        ];

        yield 'content goes into the content block' => [
            '<twig:Text>Hello {{ name }}</twig:Text>',
            "{% email_component 'Text' %}{% block content %}Hello {{ name }}{% endblock %}{% end_email_component %}",
        ];

        yield 'named blocks close the content block' => [
            '<twig:Card>Body<twig:block name="footer">Foot</twig:block></twig:Card>',
            "{% email_component 'Card' %}{% block content %}Body{% endblock %}{% block footer %}Foot{% endblock %}"
            .'{% end_email_component %}',
        ];

        yield 'nested components' => [
            '<twig:Section><twig:Text>A</twig:Text></twig:Section>',
            "{% email_component 'Section' %}{% block content %}{% email_component 'Text' %}{% block content %}A{% endblock %}"
            .'{% end_email_component %}{% endblock %}{% end_email_component %}',
        ];

        yield 'simple substitution, nested' => [
            'Hi [[Name|[[Fallback]]]]!',
            'Hi {% verbatim %}{{Name|{{Fallback}}}}{% endverbatim %}!',
        ];

        yield 'liquid tag' => [
            '[% if vip %]VIP[% endif %]',
            '{% verbatim %}{% if vip %}{% endverbatim %}VIP{% verbatim %}{% endif %}{% endverbatim %}',
        ];

        yield 'substitution inside a prop stays text' => [
            '<twig:Button href="[[TrackUrl]]" />',
            "{% email_component 'Button' with { 'href': email_trust('{{TrackUrl}}') } %}{% end_email_component %}",
        ];

        yield 'twig code is not touched' => [
            '{{ [[1, 2]]|length }} {% set a = [[1]] %} {# <twig:Nope> #}',
            '{{ [[1, 2]]|length }} {% set a = [[1]] %} {# <twig:Nope> #}',
        ];

        yield 'verbatim is not touched' => [
            '{% verbatim %}<twig:Nope>[[x]]{% endverbatim %}',
            '{% verbatim %}<twig:Nope>[[x]]{% endverbatim %}',
        ];

        yield 'line breaks of a tag are kept' => [
            "<twig:Button\n    href=\"a\"\n/>",
            "{% email_component 'Button' with { 'href': email_trust('a') }\n\n %}{% end_email_component %}",
        ];
    }

    public function testColumnsOfRowAreCounted(): void
    {
        $preLexer = new ComponentPreLexer();

        self::assertStringStartsWith(
            "{% email_component 'Row' with { 'class': email_trust('x'), 'columns': 2, 'widths': ['class:', 'class:'] } %}",
            $preLexer->preLex('<twig:Row class="x"><twig:Column>A</twig:Column><twig:Column>B</twig:Column></twig:Row>'),
        );
        // Given: not counted
        self::assertStringStartsWith(
            "{% email_component 'Row' with { 'columns': email_trust('3') } %}",
            $preLexer->preLex('<twig:Row columns="3"><twig:Column>A</twig:Column></twig:Row>'),
        );
        // No columns: no prop
        self::assertSame("{% email_component 'Row' %}{% end_email_component %}", $preLexer->preLex('<twig:Row></twig:Row>'));
        // The classes of the columns: the Row reads their widths of the CSS, the columns without one share the rest
        self::assertStringStartsWith(
            "{% email_component 'Row' with { 'columns': 3, 'widths': ['class:w-[120px]', 'class:', 'class:thumb'] } %}",
            $preLexer->preLex('<twig:Row><twig:Column class="w-[120px]">A</twig:Column><twig:Column>B</twig:Column><twig:Column class="thumb">C</twig:Column></twig:Row>'),
        );
        // A class of an expression or with Twig: neither columns nor widths, the Row counts them and reads their widths
        // when it is rendered
        foreach ([
            '<twig:Row><twig:Column :class="c">A</twig:Column><twig:Column>B</twig:Column></twig:Row>',
            '<twig:Row><twig:Column class="w-[{{ w }}%]">A</twig:Column><twig:Column>B</twig:Column></twig:Row>',
        ] as $template) {
            self::assertStringNotContainsString("'widths'", $preLexer->preLex($template), $template);
            self::assertStringNotContainsString("'columns'", $preLexer->preLex($template), $template);
        }
    }

    public function testMorePrefixes(): void
    {
        $preLexer = new ComponentPreLexer(prefixes: ['mail']);

        // "twig" is always one of the prefixes
        self::assertSame(
            "{% email_component 'Text' %}{% block content %}x{% endblock %}{% end_email_component %}"
                ."{% email_component 'Hr' %}{% end_email_component %}"
                ."{% email_component 'Hr' %}{% end_email_component %}",
            $preLexer->preLex('<mail:Text>x</mail:Text><mail:Hr /><twig:Hr />'),
        );
        // Without the prefix: HTML
        self::assertSame('<mail:Text></mail:Text>', (new ComponentPreLexer())->preLex('<mail:Text></mail:Text>'));

        $this->expectException(SyntaxError::class);
        $this->expectExceptionMessage('Expected closing tag "</mail:Text>", found "</twig:Text>"');
        $preLexer->preLex('<mail:Text>x</twig:Text>');
    }

    public function testBareTags(): void
    {
        $preLexer = new ComponentPreLexer();

        // As in JSX: a capital letter, then a small one, is a component; the same as with the prefix
        self::assertSame(
            (new ComponentPreLexer())->preLex('<twig:Container padding="32"><twig:Ui:Alert tone="success">x</twig:Ui:Alert><twig:Hr /></twig:Container>'),
            $preLexer->preLex('<Container padding="32"><Ui:Alert tone="success">x</Ui:Alert><Hr /></Container>'),
        );
        // The columns of a Row are counted too
        self::assertStringContainsString("'columns': 2", $preLexer->preLex('<Row><Column>a</Column><Column>b</Column></Row>'));
        // HTML: small letters, and the capitals of old HTML
        $html = '<table><TR><TD>x</TD></TR></table><BR><a href="#">y</a>';
        self::assertSame($html, $preLexer->preLex($html));
        // A comment of Twig is not looked into
        self::assertSame('{# <Button> #}', $preLexer->preLex('{# <Button> #}'));
        // Off: HTML
        self::assertSame('<Button>x</Button>', (new ComponentPreLexer(bareTags: false))->preLex('<Button>x</Button>'));

        $this->expectException(SyntaxError::class);
        $this->expectExceptionMessage('Expected closing tag "</Text>", found "</twig:Text>"');
        $preLexer->preLex('<Text>x</twig:Text>');
    }

    #[DataProvider('provideTemplates')]
    public function testPreLex(string $template, string $expected): void
    {
        self::assertSame($expected, (new ComponentPreLexer())->preLex($template));
    }

    #[DataProvider('provideTwigInATag')]
    public function testTwigInATagIsASpreadOnly(string $template, string $message): void
    {
        $this->expectException(SyntaxError::class);
        $this->expectExceptionMessage($message);
        (new ComponentPreLexer())->preLex($template);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideTwigInATag(): iterable
    {
        yield 'not a spread' => ['<Button {{ attributes }} />', '{{ ...attributes }} gives the props of an array'];
        yield 'nothing' => ['<Button {{ ... }} />', 'requires an array'];
        yield 'not closed' => ['<Button {{ ...a />', '"{{" is not closed'];
        yield 'a comment not closed' => ['<Button {# a />', 'A comment inside a <twig:...> tag is not closed'];
        yield 'in a slot' => ['<Card><Slot {{ ...a }}>x</Slot></Card>', 'takes only a name="..."'];
    }

    public function testCustomAliases(): void
    {
        $preLexer = new ComponentPreLexer(new SubstitutionAliases(['((', '))'], ['(%', '%)']));

        self::assertSame(
            '{% verbatim %}{{Name}}{% endverbatim %} {% verbatim %}{% if a %}{% endverbatim %} [[x]]',
            $preLexer->preLex('((Name)) (% if a %) [[x]]'),
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideInvalidTemplates(): iterable
    {
        yield 'not closed' => ['<twig:Card>text', 'Closing tag "</twig:Card>" not found'];
        yield 'wrong closing tag' => ['<twig:Card></twig:Row>', 'Expected closing tag "</twig:Card>", found "</twig:Row>"'];
        yield 'block outside a component' => ['<twig:block name="a"></twig:block>', 'must be placed directly inside a component'];
        yield 'block without a name' => ['<twig:Card><twig:block></twig:block></twig:Card>', 'requires a name'];
        yield 'unquoted value' => ['<twig:Button href=a />', 'must be quoted: href="a"; for true, false, numbers and arrays write :href="a"'];
        yield 'unquoted Twig' => ['<twig:Column width={{ w }}>A</twig:Column>', 'must be quoted: :width="w" gives the value as it is (a number, true, an array), width="{{ w }}" makes it a string'];
        yield 'unquoted expression' => ['<twig:Row :stack=false></twig:Row>', 'The value of attribute ":stack" must be quoted: :stack="false"'];
        yield 'empty dynamic prop' => ['<twig:Button :href="" />', 'requires a Twig expression'];
        yield 'substitution not closed' => ['[[Name', 'is not closed'];
    }

    #[DataProvider('provideInvalidTemplates')]
    public function testInvalidTemplate(string $template, string $message): void
    {
        $this->expectException(SyntaxError::class);
        $this->expectExceptionMessage($message);

        (new ComponentPreLexer())->preLex($template);
    }

    public function testTheDefaultTranslationDomainReachesTheContentOfTheComponents(): void
    {
        // The content of a component is an embedded template: Symfony's trans_default_domain stops at its module
        $code = (new ComponentPreLexer())->preLex("{% trans_default_domain 'emails' %}<Text>{{ 'a'|trans }}</Text><Card><twig:block name=\"footer\">{{ 'b'|trans }}</twig:block></Card>");

        self::assertStringContainsString("{% block content %}{% trans_default_domain 'emails' %}{{ 'a'|trans }}", $code);
        self::assertStringContainsString("{% block footer %}{% trans_default_domain 'emails' %}{{ 'b'|trans }}", $code);
    }
}
