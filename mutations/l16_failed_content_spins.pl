# L16_failed_content_spins: a page that cannot be drawn stays under the spinner.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            renderer.showContentError($wrapper.find(pageSelector), () => navigateToAnnotation(id, true));
~;
    $to = q~            throw error;
~;
}
s/\Q$from\E/$to/;
