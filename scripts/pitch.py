import json
import os
import re
import subprocess
import sys
import tempfile
import wave

import numpy as np
import torch
from transformers import AutoModelForSpeechSeq2Seq, AutoProcessor


def detected_language(tokens: list[str]) -> str:
    for token in tokens:
        match = re.fullmatch(r"<\|([a-z]{2,3})\|>", token)
        if match:
            return match.group(1)

    return "unknown"


def main() -> None:
    source = sys.argv[1]
    ffmpeg = os.environ.get("FFMPEG_BINARY", "ffmpeg")
    model_name = os.environ.get("PITCH_MODEL", "openai/whisper-tiny")
    with tempfile.NamedTemporaryFile(suffix=".wav", delete=False) as output:
        wav_path = output.name
    try:
        subprocess.run([ffmpeg, "-y", "-i", source, "-vn", "-ac", "1", "-ar", "16000", wav_path], check=True, capture_output=True)
        with wave.open(wav_path, "rb") as audio:
            samples = np.frombuffer(audio.readframes(audio.getnframes()), dtype=np.int16).astype(np.float32) / 32768.0
        processor = AutoProcessor.from_pretrained(model_name)
        model = AutoModelForSpeechSeq2Seq.from_pretrained(model_name)
        model.eval()
        inputs = processor(samples, sampling_rate=16000, return_attention_mask=True, return_tensors="pt")
        with torch.no_grad():
            transcribed = model.generate(**inputs, task="transcribe", max_new_tokens=400)
            translated = model.generate(**inputs, task="translate", max_new_tokens=400)
        transcript = processor.batch_decode(transcribed, skip_special_tokens=True)[0].strip()
        english_transcript = processor.batch_decode(translated, skip_special_tokens=True)[0].strip()
        language = detected_language(processor.tokenizer.convert_ids_to_tokens(transcribed[0].tolist()))
        print(json.dumps({
            "detected_language": language,
            "transcript": transcript,
            "english_transcript": english_transcript,
        }))
    finally:
        if os.path.exists(wav_path):
            os.unlink(wav_path)


if __name__ == "__main__":
    main()
