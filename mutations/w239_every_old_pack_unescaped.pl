# W239_every_old_pack_unescaped: every pack of version 1 has its escaped text turned into markup.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~ && strpbrk($json, '<>') === false~;
    $to = q~~;
}
s/\Q$from\E/$to/;
