# 08. Email Tests

An email is code like everything else: you can check it with tests. The `EmailAssertions` trait adds
assertions for a built email to PHPUnit.

```
08-testing/
└── OrderEmailTest.php    test for the email from 03-components
```

```php
use Typefoundry\Letterpress\Infrastructure\Testing\EmailAssertions;

final class OrderEmailTest extends TestCase
{
    use EmailAssertions;

    public function testContent(): void
    {
        $email = $renderer->renderHtmlAndText(new OrderEmail(/* ... */));

        self::assertEmailContainsText($email, 'Thank you for the order, Ann!');
        self::assertEmailHasLink($email, 'https://example.com/track/10234', 'Track the parcel');
        self::assertEmailHasNoErrors($email);
    }
}
```

| Assertion | What it checks |
|---|---|
| `assertEmailContainsText($email, 'text')` | the text is in the plain-text version, which is what the recipient reads |
| `assertEmailNotContainsText` | the text is not there |
| `assertEmailHtmlContains($email, '<b>x</b>')` | a piece of HTML |
| `assertEmailHasLink($email, $url, $text = null)` | a link to the URL, with the text; on failure shows all links in the email |
| `assertEmailHasSubstitution($email, 'Name')` | a substitution of the mail service in any syntax |
| `assertEmailHasUnsubscribeLink($email)` | a mail service unsubscribe link |
| `assertEmailHasNoErrors($email)` | no errors: relative links, Gmail clipping… |
| `assertEmailHasNoWarnings($email)` | neither errors nor warnings |
| `assertEmailHasWarning($email, 'text')` | there is a warning with this text |
| `assertEmailSizeBelow($email, 102)` | the email is smaller than N KB |
| `assertEmailMatchesSnapshot($email, $file)` | the HTML matches the saved one; the first run writes the file, `EMAIL_SNAPSHOTS_UPDATE=1` overwrites it |

A snapshot catches any change in the HTML, for example after an engine or theme update. Look at the diff and, if it
is expected, overwrite the snapshot.

**Run:** `vendor/bin/phpunit examples/08-testing`.
