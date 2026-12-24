# L01_locked_description_published: the description of a locked activity is published.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~    if (!$cm->get_user_visible()) {
~;
    $to = q~    if (false) {
~;
}
s/\Q$from\E/$to/;
