# W238_kept_target_emptied: a target that is a page of this book is emptied too.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~
                    && !isset($ownids[(int) $matches[1]]);~;
    $to = q~;~;
}
s/\Q$from\E/$to/;
