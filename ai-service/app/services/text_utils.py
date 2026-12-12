"""Unicode-safe text preparation. Bangla (and every other script) is preserved."""

import re
import unicodedata

# Zero-width space / BOM / word-joiner are noise. U+200C (ZWNJ) and U+200D (ZWJ)
# are KEPT on purpose: Bangla conjunct rendering depends on them.
_NOISE = dict.fromkeys(map(ord, "\u200b\ufeff\u2060"), None)
_SPACES = re.compile(r"[ \t\r\f\v]+")
_BLANKLINES = re.compile(r"\n{3,}")
_SENTENCE_END = re.compile(r"(?<=[.!?\u0964])\s+")  # includes the Bangla danda (।)


def normalize_text(text: str) -> str:
    text = unicodedata.normalize("NFKC", text).translate(_NOISE)
    text = "".join(ch for ch in text if ch in "\n\t" or unicodedata.category(ch) != "Cc")
    text = _SPACES.sub(" ", text)
    text = _BLANKLINES.sub("\n\n", text)
    return text.strip()


def build_text(title: str, description: str) -> str:
    return normalize_text(f"{title.strip()}. {description.strip()}")


def chunk_text(text: str, max_chars: int) -> list[str]:
    """Split long text into <= max_chars chunks on sentence boundaries so that
    nothing is silently discarded. Over-long sentences are hard-split."""
    if max_chars < 50:
        raise ValueError("max_chars too small")
    if len(text) <= max_chars:
        return [text]

    chunks: list[str] = []
    current = ""
    for sentence in _SENTENCE_END.split(text):
        sentence = sentence.strip()
        if not sentence:
            continue
        while len(sentence) > max_chars:
            if current:
                chunks.append(current)
                current = ""
            chunks.append(sentence[:max_chars])
            sentence = sentence[max_chars:]
        if len(current) + len(sentence) + 1 <= max_chars:
            current = f"{current} {sentence}".strip()
        else:
            if current:
                chunks.append(current)
            current = sentence
    if current:
        chunks.append(current)
    return chunks or [text[:max_chars]]


def word_tokens(text: str) -> list[str]:
    """Lower-cased word tokens. Unlike regex \\w this keeps Bangla vowel signs
    (combining marks) inside the word instead of splitting on them."""
    text = unicodedata.normalize("NFKC", text).lower()
    cleaned = "".join(" " if unicodedata.category(ch)[0] in "PSZC" else ch for ch in text)
    return cleaned.split()
