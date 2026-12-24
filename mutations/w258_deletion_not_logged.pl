# W258_deletion_not_logged: nobody is told which row went.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            if ($ondeleted) {~;
    $to = q~            if (false) {~;
}
s/\Q$from\E/$to/;
