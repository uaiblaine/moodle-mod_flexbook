# W271_restart_asks_for_a_gone_page: restart asks for a first page that may be gone, and stays on the end screen.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~await navigateToInteraction(isGlobalInteraction(first) ? first.id : 'firstpage');~;
    $to = q~await navigateToAnnotation(first.id);~;
}
s/\Q$from\E/$to/;
