# Nagamix & Agents — Independent Research Studio

生成AI時代の学習理論「Learning Throughput」を検証するための、研究補助エージェントアプリです。

## Research Statement

生成AIは学習の経済性を根本的に変えます。既存の教育理論の多くは「知識獲得（Knowledge Acquisition）そのものが認知的なボトルネックである」という前提の上に成り立っていました。しかし生成AIによって知識獲得の摩擦が下がった結果、人間の認知資源はより高次の知識構築（Knowledge Construction）へと再配分されうる — これが Learning Throughput の主張です。Learning Throughput とは、単位時間あたりに積み上がる意味のある知識構築の総量を指します。

## Research Issue

このアプリが今取り組んでいる問いは、「既存のAI Tutor研究とLearning Throughputは何を共有し、どこで分岐するのか」です。AI Tutor研究の多くは、知識獲得（記憶の定着・成績・スキャフォールディングなど）をAIがどう支援するかに焦点を当てています。Learning Throughputはそれを否定するのではなく、その先にある「知識獲得の摩擦が下がった後、その資源が知識構築にどう再配分されるか」という別の問いを立てています。

## このアプリでできること

PI（研究者本人）と Issue Analyst（LLMエージェント）のチャット形式で、この問いに使える文献のスクリーニングを進めます。

1. Issue Analyst が検索クエリ案を提示し、PIが承認する
2. OpenAlexで文献を検索し、LLMがそれぞれをこの研究課題に対して「supporting / challenging / related / pending」に分類する
3. 分類された文献（Evidence Candidate）が根拠・使い道つきでチャットに提示される
4. PIが Accept / Reject を判断し、任意でメモを残す
5. 判断が終わったら、続けて新しいクエリをリクエストできる

一件一件の論文について「使えるか使えないか」「使えるなら何のために」をPIが判断していく、文献レビューの一次スクリーニングを支援するための小さなツールです。

---
