# L15_failed_save_untold: a save a content type does not wait for fails without a word.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            if (!details.quiet) {
~;
    $to = q~            if (false) {
~;
}
s/\Q$from\E/$to/;
