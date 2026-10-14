# BE_content_rechecked_when_unchanged: A content bank item already stored is checked again on every save.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            if ((int) $stored === $contentid) {~;
    $to = q~            if (false) {~;
}
s/\Q$from\E/$to/;
