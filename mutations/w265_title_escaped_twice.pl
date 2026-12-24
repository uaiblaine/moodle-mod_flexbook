# W265_title_escaped_twice: the complete report escapes a page's title twice.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~'<td>' . $lastviewed . '</td>'~;
    $to = q~'<td>' . s($lastviewed) . '</td>'~;
}
s/\Q$from\E/$to/;
