# AC_content_choice_unvalidated: The form accepts any newly chosen content bank item.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        if ($this->is_unusable_new_content($data['contentid'] ?? 0)) {~;
    $to = q~        if (false) {~;
}
s/\Q$from\E/$to/;
