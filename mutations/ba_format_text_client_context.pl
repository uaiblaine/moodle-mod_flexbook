# BA_format_text_client_context: format_text formats under the contextid argument.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~    $context = $args['context'] ?? null;~;
    $to = q~    $context = context::instance_by_id($args['contextid'] ?? context_system::instance()->id);~;
}
s/\Q$from\E/$to/;
