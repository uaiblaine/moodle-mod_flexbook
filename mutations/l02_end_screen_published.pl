# L02_end_screen_published: the end screen goes into what core publishes of the activity.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~    $result->customdata['type'] = $interactive->type;
~;
    $to = q~    $result->customdata['type'] = $interactive->type;
    $result->customdata['endscreentext'] = $interactive->endscreentext;
~;
}
s/\Q$from\E/$to/;
