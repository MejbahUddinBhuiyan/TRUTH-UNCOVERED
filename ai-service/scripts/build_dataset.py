"""Builds the FICTIONAL labelled evaluation set -> data/eval_pairs.jsonl

Label policy (document in MODEL_EVALUATION.md): two reports are a duplicate (1) when
they describe the SAME incident; the same kind of problem at another place, or months
later, is a different incident (0).
Pairs are grouped by scenario; scenarios are split into dev (threshold tuning) and
held-out (final numbers) so the same incident never appears on both sides.
Run:  python scripts/build_dataset.py
"""

import json
from datetime import date, timedelta
from pathlib import Path

# id, category, division, district, upazila, lat, lng, EN-A, EN-B, BN-A, BN-B   (text = "title | description")
S = [
 ("Hazard", "Dhaka", "Dhaka", "Fictional Central Market", 23.8103, 90.4125,
  "Road damage near market | A large pothole near the fictional central market has caused several road accidents.",
  "Dangerous pothole beside market | Vehicles are having accidents because of a damaged road beside the fictional market.",
  "বাজারের পাশে রাস্তায় গর্ত | কাল্পনিক কেন্দ্রীয় বাজারের কাছে রাস্তায় বড় গর্তের কারণে বেশ কয়েকটি দুর্ঘটনা ঘটেছে।",
  "বাজারের পাশে বিপজ্জনক রাস্তা | বাজারের পাশের ভাঙা রাস্তার কারণে গাড়ি দুর্ঘটনায় পড়ছে।"),
 ("Bribery", "Chattogram", "Chattogram", "Fictional Port Road", 22.3569, 91.7832,
  "Money demanded for trade licence | A clerk at the fictional city office demanded cash to approve my shop's trade licence.",
  "Bribe asked at licence counter | An employee at the city office asked for extra money before approving the trade licence of my shop.",
  "ট্রেড লাইসেন্সের জন্য ঘুষ দাবি | কাল্পনিক সিটি অফিসের একজন কেরানি আমার দোকানের ট্রেড লাইসেন্স অনুমোদনের জন্য নগদ টাকা চেয়েছেন।",
  "লাইসেন্স কাউন্টারে ঘুষ চাওয়া | সিটি অফিসের এক কর্মচারী দোকানের ট্রেড লাইসেন্স দেওয়ার আগে অতিরিক্ত টাকা চেয়েছেন।"),
 ("Harassment", "Rajshahi", "Rajshahi", "Fictional Bus Stand", 24.3745, 88.6042,
  "Women harassed at bus stop | A group of men regularly tease and harass women waiting at the fictional bus stand in the evening.",
  "Evening harassment near bus stand | Women waiting for buses at the fictional bus stand are being bothered every evening by a group of men.",
  "বাস স্ট্যান্ডে নারীদের হয়রানি | কাল্পনিক বাস স্ট্যান্ডে সন্ধ্যায় একদল পুরুষ নিয়মিত নারীদের উত্ত্যক্ত করে।",
  "সন্ধ্যায় বাস স্ট্যান্ডের কাছে উত্ত্যক্ত করা | বাসের অপেক্ষায় থাকা নারীদের প্রতিদিন সন্ধ্যায় একদল পুরুষ বিরক্ত করছে।"),
 ("Extortion", "Khulna", "Khulna", "Fictional Fish Market", 22.8456, 89.5403,
  "Weekly money demanded from shopkeepers | A local group forces every shopkeeper in the fictional fish market to pay money each week.",
  "Shopkeepers forced to pay | Traders at the fictional fish market say a gang collects compulsory payments from them every week.",
  "দোকানদারদের কাছ থেকে সাপ্তাহিক চাঁদা | কাল্পনিক মাছের বাজারের প্রতিটি দোকানদারকে একটি স্থানীয় দল প্রতি সপ্তাহে টাকা দিতে বাধ্য করছে।",
  "ব্যবসায়ীদের জোর করে টাকা আদায় | মাছের বাজারের ব্যবসায়ীরা জানান, একটি দল প্রতি সপ্তাহে তাদের কাছ থেকে বাধ্যতামূলক টাকা তুলছে।"),
 ("Land Grabbing", "Sylhet", "Sylhet", "Fictional Haor Village", 24.8949, 91.8687,
  "Widow's land fenced by neighbours | Powerful neighbours put a fence around the farmland of a widow in the fictional haor village.",
  "Farmland of widow occupied | Influential men in the fictional haor village have occupied and fenced the land belonging to a widow.",
  "বিধবার জমি ঘিরে ফেলা হয়েছে | কাল্পনিক হাওর গ্রামে প্রভাবশালী প্রতিবেশীরা এক বিধবার কৃষিজমির চারপাশে বেড়া দিয়েছে।",
  "বিধবার জমি দখল | কাল্পনিক হাওর গ্রামে প্রভাবশালী কিছু লোক এক বিধবার জমি দখল করে ঘিরে রেখেছে।"),
 ("Corruption", "Rangpur", "Rangpur", "Fictional Primary School", 25.7439, 89.2752,
  "School repair money misused | Funds meant for repairing the fictional primary school roof were taken and the roof is still broken.",
  "Roof repair funds missing | The money allocated to fix the roof of the fictional primary school disappeared and nothing was repaired.",
  "বিদ্যালয় মেরামতের টাকা আত্মসাৎ | কাল্পনিক প্রাথমিক বিদ্যালয়ের ছাদ মেরামতের বরাদ্দ টাকা আত্মসাৎ হয়েছে, ছাদ এখনো ভাঙা।",
  "ছাদ মেরামতের অর্থ উধাও | কাল্পনিক প্রাথমিক বিদ্যালয়ের ছাদ ঠিক করার বরাদ্দ অর্থ হারিয়ে গেছে, কোনো কাজ হয়নি।"),
 ("Hazard", "Barishal", "Barishal", "Fictional Girls School Road", 22.7010, 90.3535,
  "Open manhole near school | An uncovered manhole on the road in front of the fictional girls school may injure children.",
  "Uncovered drain hole on school road | There is a deep open hole without a cover on the road by the fictional girls school, dangerous for students.",
  "স্কুলের সামনে খোলা ম্যানহোল | কাল্পনিক বালিকা বিদ্যালয়ের সামনের রাস্তায় ঢাকনাহীন ম্যানহোল শিশুদের জন্য ঝুঁকিপূর্ণ।",
  "স্কুলের রাস্তায় ঢাকনা ছাড়া গর্ত | কাল্পনিক বালিকা বিদ্যালয়ের পাশে রাস্তায় ঢাকনাবিহীন গভীর গর্ত শিক্ষার্থীদের জন্য বিপজ্জনক।"),
 ("Bribery", "Mymensingh", "Mymensingh", "Fictional District Hospital", 24.7471, 90.4203,
  "Money for hospital bed | A ward worker at the fictional district hospital demanded money to give my father a bed.",
  "Bribe for admission bed | Staff in the fictional district hospital asked for cash before allowing my father to be admitted to a bed.",
  "হাসপাতালে বেডের জন্য টাকা দাবি | কাল্পনিক জেলা হাসপাতালের ওয়ার্ড কর্মী বাবাকে বেড দেওয়ার জন্য টাকা চেয়েছে।",
  "ভর্তির জন্য ঘুষ | কাল্পনিক জেলা হাসপাতালের কর্মীরা বাবাকে বেডে ভর্তি করার আগে নগদ টাকা চেয়েছে।"),
 ("Hazard", "Chattogram", "Cumilla", "Fictional Lakeside Road", 23.4607, 91.1809,
  "Hanging electric wire | A live electric wire is hanging very low across the road near the fictional lakeside and could kill someone.",
  "Dangerous low power cable | A low-hanging power cable crosses the road by the fictional lakeside and is a serious risk to people.",
  "ঝুলে থাকা বিদ্যুতের তার | কাল্পনিক লেকের পাশে রাস্তার উপর একটি বিদ্যুতের তার খুব নিচু হয়ে ঝুলছে, প্রাণহানির আশঙ্কা আছে।",
  "বিপজ্জনক নিচু বিদ্যুৎ লাইন | কাল্পনিক লেকের পাশে রাস্তা পার হওয়া একটি নিচু বিদ্যুৎ লাইন মানুষের জন্য মারাত্মক ঝুঁকি।"),
 ("Corruption", "Rajshahi", "Bogura", "Fictional Union Council", 24.8465, 89.3773,
  "Relief rice stolen | The chairman of the fictional union council sold relief rice that was meant for poor families.",
  "Relief rice sold in market | Rice supplied for poor families in the fictional union was sold by the council chairman instead of being distributed.",
  "ত্রাণের চাল চুরি | কাল্পনিক ইউনিয়ন পরিষদের চেয়ারম্যান দরিদ্র পরিবারের জন্য আসা ত্রাণের চাল বিক্রি করে দিয়েছেন।",
  "ত্রাণের চাল বাজারে বিক্রি | ইউনিয়নের গরিব পরিবারের জন্য বরাদ্দ চাল বিতরণ না করে চেয়ারম্যান বিক্রি করেছেন।"),
 ("Extortion", "Dhaka", "Narayanganj", "Fictional River Ghat", 23.6238, 90.5000,
  "Illegal toll at ghat | Men at the fictional river ghat collect a forced toll from every boat owner before they can load goods.",
  "Boat owners forced to pay toll | Boat owners at the fictional ghat must pay a compulsory fee to local men or they are not allowed to load cargo.",
  "ঘাটে অবৈধ চাঁদা | কাল্পনিক নদীর ঘাটে মালামাল তোলার আগে প্রতিটি নৌকার মালিকের কাছ থেকে জোর করে চাঁদা নেওয়া হয়।",
  "নৌকার মালিকদের টাকা দিতে বাধ্য করা | কাল্পনিক ঘাটে স্থানীয় লোকদের টাকা না দিলে নৌকার মালিকদের মাল তুলতে দেওয়া হয় না।"),
 ("Harassment", "Dhaka", "Gazipur", "Fictional Garment Factory", 24.0023, 90.4264,
  "Supervisor harasses workers | A supervisor at the fictional garment factory threatens and sexually harasses women workers on night shift.",
  "Night shift harassment by supervisor | Women on the night shift at the fictional garment factory are being threatened and harassed by their supervisor.",
  "সুপারভাইজারের হয়রানি | কাল্পনিক পোশাক কারখানার একজন সুপারভাইজার রাতের শিফটে নারী শ্রমিকদের হুমকি দেয় ও যৌন হয়রানি করে।",
  "রাতের শিফটে সুপারভাইজারের নির্যাতন | কাল্পনিক পোশাক কারখানায় রাতের শিফটের নারী শ্রমিকদের সুপারভাইজার হুমকি ও হয়রানি করছে।"),
 ("Land Grabbing", "Khulna", "Jashore", "Fictional Embankment", 23.1665, 89.2081,
  "Embankment land occupied | Local leaders built shops on the public embankment land near the fictional canal.",
  "Public embankment taken over | Shops are being built illegally by influential people on the government embankment beside the fictional canal.",
  "বাঁধের জমি দখল | কাল্পনিক খালের কাছে সরকারি বাঁধের জমিতে স্থানীয় নেতারা দোকান তুলেছেন।",
  "সরকারি বাঁধ দখল | কাল্পনিক খালের পাশে সরকারি বাঁধে প্রভাবশালীরা অবৈধভাবে দোকান নির্মাণ করছে।"),
 ("Hazard", "Dhaka", "Dhaka", "Fictional Mirpur Block", 23.8223, 90.3654,
  "Blocked drain floods road | A blocked drain in the fictional Mirpur block makes the road flood after every rain and people cannot walk.",
  "Waterlogging because of clogged drain | After each rainfall the road in the fictional Mirpur block is under water because the drain is clogged.",
  "বন্ধ ড্রেনে রাস্তায় পানি | কাল্পনিক মিরপুর ব্লকে ড্রেন বন্ধ থাকায় প্রতিবার বৃষ্টির পর রাস্তা ডুবে যায়, মানুষ হাঁটতে পারে না।",
  "ড্রেন আটকে জলাবদ্ধতা | কাল্পনিক মিরপুর ব্লকে ড্রেন আটকে থাকার কারণে প্রতিবার বৃষ্টির পর রাস্তায় পানি জমে।"),
 ("Bribery", "Sylhet", "Sylhet", "Fictional Police Outpost", 24.9000, 91.8700,
  "Police asked money for complaint | An officer at the fictional police outpost refused to record my complaint unless I paid him.",
  "Bribe to file a complaint | At the fictional police outpost I was told my complaint would be written only if I gave money to the officer.",
  "অভিযোগ নিতে পুলিশের ঘুষ দাবি | কাল্পনিক পুলিশ ফাঁড়ির এক কর্মকর্তা টাকা না দিলে আমার অভিযোগ নিতে রাজি হননি।",
  "অভিযোগ লিখতে ঘুষ | কাল্পনিক পুলিশ ফাঁড়িতে বলা হলো কর্মকর্তাকে টাকা দিলে তবেই আমার অভিযোগ লেখা হবে।"),
 ("Corruption", "Dhaka", "Tangail", "Fictional Rural Road", 24.2513, 89.9167,
  "Road built with fake bills | The contractor of the fictional rural road submitted bills for materials that were never used.",
  "False bills for road work | Paperwork for the fictional rural road shows materials that were never actually used in construction.",
  "ভুয়া বিলে রাস্তা নির্মাণ | কাল্পনিক গ্রামীণ রাস্তার ঠিকাদার এমন সামগ্রীর বিল জমা দিয়েছেন যা কখনো ব্যবহার হয়নি।",
  "রাস্তার কাজে মিথ্যা বিল | কাল্পনিক গ্রামীণ রাস্তার কাগজপত্রে এমন সামগ্রী দেখানো হয়েছে যা নির্মাণে ব্যবহারই হয়নি।"),
 ("Hazard", "Rangpur", "Rangpur", "Fictional Canal Bridge", 25.7500, 89.2500,
  "Collapsing footbridge | The wooden footbridge over the fictional canal is cracking and could collapse under people walking to school.",
  "Footbridge about to fall | The old wooden bridge over the fictional canal is breaking apart and is unsafe for children going to school.",
  "ভেঙে পড়ার উপক্রম সাঁকো | কাল্পনিক খালের কাঠের সাঁকোটি ফেটে গেছে এবং স্কুলগামী মানুষের ওপর ভেঙে পড়তে পারে।",
  "পড়ে যাওয়ার মতো সেতু | কাল্পনিক খালের পুরনো কাঠের সেতু ভেঙে পড়ছে, স্কুলে যাওয়া শিশুদের জন্য অনিরাপদ।"),
 ("Harassment", "Dhaka", "Dhaka", "Fictional Coaching Centre", 23.7500, 90.3900,
  "Teacher harasses students | A coaching teacher at the fictional centre sends inappropriate messages to girl students and threatens them.",
  "Inappropriate messages from tutor | A tutor at the fictional coaching centre keeps sending improper messages to girls and threatens them if they complain.",
  "শিক্ষকের হয়রানি | কাল্পনিক কোচিং সেন্টারের এক শিক্ষক ছাত্রীদের অনুচিত বার্তা পাঠায় এবং হুমকি দেয়।",
  "গৃহশিক্ষকের অনুচিত বার্তা | কাল্পনিক কোচিং সেন্টারের এক শিক্ষক মেয়েদের অনবরত অনুচিত বার্তা পাঠায়, অভিযোগ করলে হুমকি দেয়।"),
]

DEV_COUNT = 11  # scenarios 0..10 tune thresholds, 11..17 are held-out
BASE = date(2026, 11, 20)


def rep(i, text, *, lat, lng, loc, d, time="10:30", gps=True):
    title, desc = (p.strip() for p in text.split("|", 1))
    cat, _div, _dist, _upa, _la, _ln = S[i][0], S[i][1], S[i][2], S[i][3], S[i][4], S[i][5]
    return {
        "id": 0, "title": title, "description": desc, "category": cat,
        "incident_date": d.isoformat(), "incident_time": time,
        "latitude": lat if gps else None, "longitude": lng if gps else None,
        "division": loc[0], "district": loc[1], "upazila_or_location": loc[2],
    }


def base_rep(i, text, d, *, gps=True, time="10:30", shift=(0.0, 0.0)):
    cat, div, dist, upa, la, ln = S[i][:6]
    return rep(i, text, lat=round(la + shift[0], 6), lng=round(ln + shift[1], 6), loc=(div, dist, upa), d=d, time=time, gps=gps)


def typo(text: str) -> str:
    out = list(text)
    for pos in range(7, len(out) - 2, 23):          # deterministic character swaps
        out[pos], out[pos + 1] = out[pos + 1], out[pos]
    return "".join(out)


pairs = []


def add(kind, label, scen_ids, a, b):
    n = len(pairs) + 1
    split = "dev" if max(scen_ids) < DEV_COUNT else "heldout" if min(scen_ids) >= DEV_COUNT else None
    if split is None:
        return
    a, b = dict(a, id=n * 2 - 1), dict(b, id=n * 2)
    pairs.append({"pair_id": f"P{n:03d}", "scenarios": sorted(set(scen_ids)), "split": split, "kind": kind, "label": label, "a": a, "b": b})


for i, s in enumerate(S):
    d = BASE + timedelta(days=i)
    en_a, en_b, bn_a, bn_b = s[6], s[7], s[8], s[9]
    A_en = base_rep(i, en_a, d)
    B_en = base_rep(i, en_b, d, shift=(0.0006, 0.0004), time="11:15")
    B_bn = base_rep(i, bn_b, d + timedelta(days=1), shift=(0.0004, 0.0006), time="09:50")
    A_bn = base_rep(i, bn_a, d, time="10:00")
    add("dup_en_en", 1, [i], A_en, B_en)
    add("dup_bn_bn", 1, [i], A_bn, B_bn)
    add("dup_en_bn", 1, [i], A_en, B_bn)

    # same text type, FAR location (another scenario's coordinates / division) -> not the same incident
    j = (i + 1) % DEV_COUNT if i < DEV_COUNT else DEV_COUNT + ((i - DEV_COUNT + 1) % (len(S) - DEV_COUNT))
    far = base_rep(i, en_b, d, shift=(S[j][4] - S[i][4], S[j][5] - S[i][5]))
    far["division"], far["district"], far["upazila_or_location"] = S[j][1], S[j][2], S[j][3]
    add("similar_text_far_location", 0, [i, j], A_en, far)

    # different incident, same place and day
    other = base_rep(i, S[j][6], d)
    add("same_place_different_incident", 0, [i, j], A_en, other)

    # same story months later -> repeated, separate incident
    later = base_rep(i, en_b, d + timedelta(days=95), shift=(0.0005, 0.0003))
    add("repeated_incident_other_date", 0, [i], A_en, later)

for i in range(6):   # missing GPS, same district, still the same incident
    d = BASE + timedelta(days=i)
    add("dup_missing_gps", 1, [i], base_rep(i, S[i][6], d, gps=False), base_rep(i, S[i][7], d, gps=False, time=None))

for i in (0, 1, 2, 3, 11, 12):   # spelling mistakes + approximate/wrong time
    d = BASE + timedelta(days=i)
    t = S[i][7]
    title, desc = t.split("|", 1)
    noisy = f"{typo(title.strip())} | {typo(desc.strip())}"
    add("dup_spelling_and_wrong_time", 1, [i], base_rep(i, S[i][6], d, time="09:00"), base_rep(i, noisy, d, time="21:40"))

for i in (13, 14):   # incomplete (very short) description of the same incident
    d = BASE + timedelta(days=i)
    short = S[i][7].split("|")[0].strip() + " | " + S[i][7].split("|")[1].strip().split(".")[0] + "."
    add("dup_incomplete_description", 1, [i], base_rep(i, S[i][6], d), base_rep(i, short, d, gps=False))

for i in (4, 5):     # long description (repeats details; exercises chunking)
    d = BASE + timedelta(days=i)
    long_desc = S[i][6].split("|", 1)[1].strip() + " " + " ".join(
        f"This has been going on for weeks and many residents are worried about what will happen next ({k})." for k in range(25))
    long_a = f"{S[i][6].split('|')[0].strip()} | {long_desc}"
    add("dup_long_description", 1, [i], base_rep(i, long_a, d), base_rep(i, S[i][7], d))

out = Path(__file__).resolve().parents[1] / "data" / "eval_pairs.jsonl"
out.parent.mkdir(parents=True, exist_ok=True)
with out.open("w", encoding="utf-8") as f:
    for p in pairs:
        f.write(json.dumps(p, ensure_ascii=False) + "\n")

dev = [p for p in pairs if p["split"] == "dev"]
held = [p for p in pairs if p["split"] == "heldout"]
pos = sum(p["label"] for p in pairs)
print(f"wrote {len(pairs)} pairs -> {out}")
print(f"dev={len(dev)} heldout={len(held)} duplicates={pos} non-duplicates={len(pairs) - pos}")
