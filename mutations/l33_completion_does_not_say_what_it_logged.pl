# L33_completion_does_not_say_what_it_logged: a completion by view or by hand passes for one that brought the answers.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~thisItem.answerslogged = completionDetails.hasDetails === true;~;
    $to = q~thisItem.answerslogged = true;~;
}
s/\Q$from\E/$to/;
