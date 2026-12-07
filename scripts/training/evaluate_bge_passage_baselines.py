"""Build deterministic validation passage candidates and evaluate frozen baselines."""
from __future__ import annotations
import argparse, json, re
from pathlib import Path
from evaluate_bge_baselines import PREFIX, TOKENS, embed, metrics, bm25_rank
import torch
from transformers import AutoModel, AutoTokenizer

STOP=set("the and for with from that this are was were have has into about not can will their they which using based paper study method methods results model models data our its also than each other".split())
def words(t): return {w.casefold() for w in TOKENS.findall(t) if len(w)>2 and w.casefold() not in STOP}
def read(path): return [json.loads(x) for x in Path(path).open(encoding='utf-8') if x.strip()]
def pick(passages, val):
    needed={x['paper_id']:words(x['abstract']['text']) for x in val}; selected={}
    for row in Path(passages).open(encoding='utf-8'):
        r=json.loads(row); pid=r.get('paper_id')
        if pid not in needed: continue
        text=r.get('text',''); shared=needed[pid]&words(text)
        if len(words(text))<70 or len(shared)<12 or len(shared)/max(1,len(needed[pid]))<.10 or 'references' in text.casefold()[:150]: continue
        score=(len(shared),len(words(text)),-int(r.get('ordinal',0)))
        if pid not in selected or score>selected[pid][0]: selected[pid]=(score,r)
    return selected
def main():
 p=argparse.ArgumentParser(); p.add_argument('--inputs',type=Path,required=True); p.add_argument('--passages',type=Path,required=True); p.add_argument('--bge',type=Path,required=True); p.add_argument('--output',type=Path,required=True); a=p.parse_args()
 if a.output.exists(): raise FileExistsError(a.output)
 val=[x for x in read(a.inputs/'split_manifest.jsonl') if x['split']=='validation']; chosen=pick(a.passages,val); data=[{**x,'abstract':{'text':chosen[x['paper_id']][1]['text']},'passage_id':chosen[x['paper_id']][1]['passage_id']} for x in val if x['paper_id'] in chosen]
 a.output.mkdir(parents=True); tok=AutoTokenizer.from_pretrained(a.bge,local_files_only=True); model=AutoModel.from_pretrained(a.bge,local_files_only=True)
 sim=embed(model,tok,[x['title']['text'] for x in data],True)@embed(model,tok,[x['abstract']['text'] for x in data],False).T; ranks=[torch.argsort(sim[i],descending=True).tolist().index(i)+1 for i in range(len(data))]
 report={'track':'title_to_grounded_passage','candidate_count':len(data),'missing_own_candidate':len(val)-len(data),'selection':'abstract-support >=12 content terms and >=10% coverage','models':{'bge_small_en_v1_5_pretrained':metrics(ranks),'bm25':metrics(bm25_rank(data,data))}}
 del model
 try:
  tok=AutoTokenizer.from_pretrained('sentence-transformers/all-MiniLM-L6-v2',local_files_only=True); model=AutoModel.from_pretrained('sentence-transformers/all-MiniLM-L6-v2',local_files_only=True); sim=embed(model,tok,[x['title']['text'] for x in data],False)@embed(model,tok,[x['abstract']['text'] for x in data],False).T; report['models']['minilm_pretrained']={**metrics([torch.argsort(sim[i],descending=True).tolist().index(i)+1 for i in range(len(data))]),'status':'available'}
 except Exception as e: report['models']['minilm_pretrained']={'status':'unresolved','error':str(e)}
 (a.output/'passage_baseline_report.json').write_text(json.dumps(report,indent=2),encoding='utf-8'); print(json.dumps(report,indent=2))
if __name__=='__main__': main()
