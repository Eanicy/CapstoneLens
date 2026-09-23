# High-similarity OpenAlex test proposal

This is a test fixture for checking whether the proposal assessment retrieves a broad, highly related set of OpenAlex papers. It deliberately uses common, well-established research language. It is not an originality claim and must not be submitted as a student's own proposal.

## Submit Proposal entries

| Form entry | Test value |
| --- | --- |
| Project Title | Deep Learning for Medical Image Classification Using Convolutional Neural Networks |
| Problem Statement | Medical-image interpretation can be time-consuming and inconsistent when clinicians must review large volumes of X-ray and MRI images. This project investigates whether deep learning can classify medical images into clinically relevant categories using publicly available datasets. |
| Existing Solutions | Existing research commonly uses convolutional neural networks, transfer learning, ResNet architectures, TensorFlow, PyTorch, and image preprocessing to classify X-ray, MRI, CT, and dermoscopy images. Many studies report accuracy, sensitivity, specificity, precision, recall, F1 score, and AUC. |
| Research or Practice Gaps | Published methods vary in dataset composition, preprocessing, train-test splitting, explainability, and reporting of sensitivity and specificity. A reproducible student-scale comparison of baseline CNN and transfer-learning models on a clearly documented public dataset is needed. |
| Key Objectives | 1. Prepare a public medical-image dataset for supervised image classification.\n2. Train a baseline convolutional neural network and a transfer-learning model.\n3. Compare accuracy, precision, recall, F1 score, sensitivity, specificity, and AUC.\n4. Provide visual explanations using Grad-CAM and document limitations, bias, and privacy considerations. |
| Proposed Solution | Build a web-based research prototype that trains and evaluates convolutional neural-network models for medical-image classification. The prototype will provide reproducible preprocessing, model training, evaluation dashboards, confusion matrices, and Grad-CAM explanations for selected predictions. |
| Target Users / Demographics | Medical imaging researchers, health-informatics students, and clinical educators using public and de-identified datasets. |
| Proposed Technologies | Python, TensorFlow, PyTorch, convolutional neural networks, deep learning, transfer learning, medical image classification, Grad-CAM, FastAPI, React |
| Methodology | Conduct a literature review; select a public, de-identified image dataset; preprocess and split the data; train a baseline CNN and transfer-learning model; evaluate accuracy, precision, recall, F1 score, sensitivity, specificity, AUC, and confusion matrices; perform error analysis and document ethical limitations. |
| Expected Duration (weeks) | 16 |

## Team entries

| Member name | Role | Skills |
| --- | --- | --- |
| Test Member One | Machine-learning developer | Python, TensorFlow, PyTorch, deep learning, data preprocessing |
| Test Member Two | Full-stack developer and evaluator | React, FastAPI, data visualization, testing, documentation |

## Video pitch

Upload `test-fixtures/realworld-proposals/high-similarity-openalex-pitch.mp4`.

The narration intentionally repeats the proposal's broad research terms—deep learning, convolutional neural networks, transfer learning, medical image classification, TensorFlow, PyTorch, and evaluation metrics—so it aligns with the written test fixture.

## Expected retrieval behavior

The assessment should generate broad OpenAlex searches from the technologies and methodology fields and retrieve many papers related to deep learning and medical-image classification. Exact counts and rankings depend on the live OpenAlex index, its availability, and duplicate removal.
