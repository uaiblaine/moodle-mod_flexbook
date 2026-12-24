# L19_refresh_told_too_late: a refresh takes the page away before its listeners read it.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            if (annotation?.completed) {
                $message.remove();
            }
~;
    $to = q~            $message.remove();
~;
}
s/\Q$from\E/$to/;
