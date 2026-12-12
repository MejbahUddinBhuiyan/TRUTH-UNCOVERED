"""Print the current commit hash of the model repo so you can pin MODEL_REVISION in .env.
Needs internet once.   python scripts/pin_model.py [model_name]"""

import sys

from huggingface_hub import HfApi

name = sys.argv[1] if len(sys.argv) > 1 else "intfloat/multilingual-e5-small"
info = HfApi().model_info(name)
print(f"MODEL_NAME={name}")
print(f"MODEL_REVISION={info.sha}")
print(f"license={getattr(info, 'card_data', None) and info.card_data.get('license')}")
