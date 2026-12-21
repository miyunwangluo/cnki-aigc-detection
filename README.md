# 知网AIGC检测对照平台（非官方）｜实测整体结果一致率约99%的论文AI检测工具

面向论文作者与教育工作者的 AIGC 检测会员平台。项目已进行与知网检测结果的实际对照测试，在当前测试集上整体结果一致率约为 99%；该数值是整体检测结论口径，不代表每篇论文的 AI 率数值相同。

本仓库只发布 ThinkPHP 会员门户、公开工具页、Admin 后台与网关代码，不包含其他服务端源码。实际检测服务需要先在 [智检学术上游平台](https://xueshu.51hots.com) 开通会员并创建 API Key；部署后加入 QQ 群领取体验额度。API Key 只配置在服务器端，不提交到 GitHub。

## 界面预览

| 首页 | AIGC 检测工具 |
| --- | --- |
| ![首页](docs/screenshots/homepage.png) | ![AIGC 检测工具](docs/screenshots/service-aigc-check.png) |

## 主要功能

- 知网风格 AIGC 检测工具页公开可浏览，任务提交需会员登录
- 会员余额、调用账单、充值订单与钱包流水
- 邀请奖励、每日签到、余额卡兑换
- Admin 会员、订单、套餐、本地服务价格与上游服务状态管理
- `/install` 首次安装向导：连接 MySQL、初始化空数据库、创建 Admin
- 失败任务释放本地费用预留；重复请求按 Request ID 处理

## 上游服务开通

1. 访问 [智检学术上游平台](https://xueshu.51hots.com) 开通会员。
2. 在上游平台创建 API Key。
3. 部署 ThinkPHP 后，将 API Key 配置到服务器端环境变量/Secret。
4. 加入 QQ 群，按群公告领取体验额度。

会员使用 ThinkPHP 网页时不需要在浏览器填写上游 Key。上游平台会员费用与 ThinkPHP 本地会员服务价格分别结算。

## 安装

要求 PHP 8.2+、Composer 2、MySQL 8，并启用 `pdo_mysql`、`mbstring`、`openssl`、`bcmath`、`curl`、`fileinfo`。

```bash
composer install
php think run -H 127.0.0.1 -p 8092
```

生产环境请将 Web document root 指向 `public/`。首次访问进入 `/install`；填写 MySQL 连接和 Admin 密码后，安装器只接受空数据库，不会清理或覆盖已有数据。

## 关键词

知网AIGC检测、知网AIGC检测工具、知网AI检测、论文AIGC检测、论文AI率检测、AIGC检测报告、AI生成内容检测、知网风格AIGC检测、论文检测系统、ThinkPHP 8 会员平台、AIGC检测源码、降重、降AI。

## QQ 交流群

![智检学术 QQ 交流群二维码](docs/qrcode_1797817518913.jpg)

## 免责声明

“知网”及相关商标归其权利人所有。本项目是独立第三方软件，不是中国知网官方接口或授权产品。99% 指当前测试集上的整体检测结论一致率，不代表每篇论文的 AI 率相同，也不保证未来样本或其他版本保持相同结果。

## License

Apache-2.0，详见 [LICENSE.txt](LICENSE.txt)。