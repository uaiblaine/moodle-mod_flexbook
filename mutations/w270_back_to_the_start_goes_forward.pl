# W270_back_to_the_start_goes_forward: back to the address the book was opened at asks for a page that may be gone.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~await navigateToInteraction('firstpage', false, 'prev', true);~;
    $to = q~await navigateToAnnotation(annotations[0].id);~;
}
s/\Q$from\E/$to/;
