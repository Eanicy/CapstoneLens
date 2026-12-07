"""Measure warm query latency for a compact weak-CNN index."""
import argparse, json, time
from pathlib import Path
import numpy as np
import torch
import sys
ROOT=Path(__file__).resolve().parents[1]
sys.path.insert(0,str(ROOT))
from retrieval_models.cnn import encode_texts, load_checkpoint

def rows(path):
    return [json.loads(x) for x in Path(path).open(encoding='utf-8') if x.strip()]

def main():
    p=argparse.ArgumentParser(); p.add_argument('--index',required=True,type=Path); p.add_argument('--checkpoint',required=True,type=Path); p.add_argument('--queries',required=True,type=Path); p.add_argument('--output',required=True,type=Path); a=p.parse_args()
    if a.output.exists(): raise FileExistsError(a.output)
    torch.set_num_threads(min(4,torch.get_num_threads())); m=json.loads((a.index/'manifest.json').read_text()); v=np.memmap(a.index/m['vectors']['file'],mode='r',dtype=np.float16,shape=tuple(m['vectors']['shape']))
    model,vocab,_=load_checkpoint(a.checkpoint,'encoder'); q=[r['anchor_text'] for r in rows(a.queries)[:20]]
    times=[]; top=[]
    for text in q:
        start=time.perf_counter(); vector=encode_texts(model,vocab,[text],256)[0].numpy(); score=v @ vector; top.append(int(np.argmax(score))); times.append(time.perf_counter()-start)
    result={'queries':len(q),'warm_latency_seconds':{'median':float(np.median(times)),'p95':float(np.percentile(times,95))},'index_rows':int(v.shape[0]),'top_positions':top,'float16_fidelity':'not measured: original float32 corpus vectors were intentionally not retained; no equivalence claim is made','cold_latency':'not measured separately'}
    a.output.parent.mkdir(parents=True,exist_ok=True); a.output.write_text(json.dumps(result,indent=2)+'\n'); print(json.dumps(result))
if __name__=='__main__': main()
