# CBD_restore_empty_hash_binds: The empty file's hash binds an interaction to whatever item holds an empty file.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~if ($hash !== '' && $hash !== sha1('')) {~;
    $to = q~if ($hash !== '') {~;
}
s/\Q$from\E/$to/;
