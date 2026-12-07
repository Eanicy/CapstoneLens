"""Evaluate fixed title-to-abstract validation baselines from a BGE input freeze."""
from __future__ import annotations
import argparse, collections, json, math, re, time
from pathlib import Path
import torch
from torch.nn import functional as F
from transformers import AutoModel, AutoTokenizer

PREFIX = "Represent this sentence for searching relevant passages: "
TOKENS = re.compile(r"[A-Za-z0-9]+")

def rows(path):
    return [json.loads(line) for line in Path(path).open(encoding="utf-8") if line.strip()]

def embed(model, tokenizer, texts, query):
    out=[]; model.eval()
    with torch.no_grad():
        for start in range(0,len(texts),8):
            values=[PREFIX+x for x in texts[start:start+8]] if query else texts[start:start+8]
            encoded=tokenizer(values,padding=True,truncation=True,max_length=128,return_tensors="pt")
            states=model(**encoded).last_hidden_state; mask=encoded["attention_mask"].unsqueeze(-1)
            out.append(F.normalize((states*mask).sum(1)/mask.sum(1).clamp(min=1),p=2,dim=1))
    return torch.cat(out)

def metrics(ranks):
    n=len(ranks)
    return {"queries":n,"missing_own_candidate":0,"mrr":sum(1/r for r in ranks)/n,"recall_at_10":sum(r<=10 for r in ranks)/n,"recall_at_50":sum(r<=50 for r in ranks)/n}

def bm25_rank(queries, docs):
    doc_tokens=[TOKENS.findall(x["abstract"]["text"].casefold()) for x in docs]; n=len(docs)
    df=collections.Counter(t for d in doc_tokens for t in set(d)); avg=sum(map(len,doc_tokens))/n
    ranks=[]
    for query in queries:
        score=[]
        for doc, terms in zip(docs,doc_tokens):
            counts=collections.Counter(terms); value=0
            for term in set(TOKENS.findall(query["title"]["text"].casefold())):
                if term in counts:
                    idf=math.log(1+(n-df[term]+.5)/(df[term]+.5)); value+=idf*counts[term]*2.2/(counts[term]+1.2*(1-.75+.75*len(terms)/avg))
            score.append(value)
        order=sorted(range(n),key=lambda i:(-score[i],docs[i]["paper_id"])); ranks.append(order.index(next(i for i,d in enumerate(docs) if d["paper_id"]==query["paper_id"]))+1)
    return ranks

def main():
    p=argparse.ArgumentParser(); p.add_argument("--inputs",type=Path,required=True); p.add_argument("--bge",type=Path,required=True); p.add_argument("--output",type=Path,required=True); a=p.parse_args()
    if a.output.exists(): raise FileExistsError(a.output)
    all_rows=rows(a.inputs/"split_manifest.jsonl"); data=[x for x in all_rows if x["split"]=="validation"]
    a.output.mkdir(parents=True); report={"track":"title_to_abstract","candidate_count":len(data),"input_manifest":str(a.inputs),"models":{}}
    started=time.perf_counter(); btoken=AutoTokenizer.from_pretrained(a.bge,local_files_only=True); bmodel=AutoModel.from_pretrained(a.bge,local_files_only=True)
    score=embed(bmodel,btoken,[x["title"]["text"] for x in data],True)@embed(bmodel,btoken,[x["abstract"]["text"] for x in data],False).T
    bge_ranks=[]
    for i,row in enumerate(data): bge_ranks.append(torch.argsort(score[i],descending=True).tolist().index(i)+1)
    report["models"]["bge_small_en_v1_5_pretrained"]={**metrics(bge_ranks),"revision":a.bge.name,"seconds":time.perf_counter()-started}
    report["models"]["bm25"]={**metrics(bm25_rank(data,data)),"tokenizer":"lowercase_alphanumeric_bm25"}
    del bmodel, btoken, score; torch.cuda.empty_cache() if torch.cuda.is_available() else None
    try:
        mtok=AutoTokenizer.from_pretrained("sentence-transformers/all-MiniLM-L6-v2",local_files_only=True); m=AutoModel.from_pretrained("sentence-transformers/all-MiniLM-L6-v2",local_files_only=True)
        sim=embed(m,mtok,[x["title"]["text"] for x in data],False)@embed(m,mtok,[x["abstract"]["text"] for x in data],False).T
        ranks=[torch.argsort(sim[i],descending=True).tolist().index(i)+1 for i in range(len(data))]
        report["models"]["minilm_pretrained"]={**metrics(ranks),"status":"available"}
    except Exception as exc: report["models"]["minilm_pretrained"]={"status":"unresolved","error":str(exc)}
    (a.output/"validation_baseline_report.json").write_text(json.dumps(report,indent=2),encoding="utf-8")
    (a.output/"query_ranks.json").write_text(json.dumps({"bge":bge_ranks},indent=2),encoding="utf-8")
    print(json.dumps(report,indent=2))
if __name__=="__main__": main()
