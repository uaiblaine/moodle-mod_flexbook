# BSD_restore_defaults_any_user: Write the per-type defaults for any restoring user.
# Literal text on both sides: \Q quotes the pattern.
BEGIN {
    $from = q~if (empty($data) || !$this->user_may_write_settings()) {~;
    $to = q~if (empty($data)) {~;
}
s/\Q$from\E/$to/;
