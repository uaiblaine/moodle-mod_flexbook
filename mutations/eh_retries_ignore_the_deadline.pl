# EH_retries_ignore_the_deadline: The retries run however late it is.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            if ($late()) {
                break;
            }
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
