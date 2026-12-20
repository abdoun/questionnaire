<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\RequestStack;
use App\Entity\Questions;
use App\Entity\Suggestions;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route("/suggestions")]
class SuggestionsController extends AbstractController
{
    public function __construct(
        private RequestStack $requestStack,
        private ManagerRegistry $doctrine,
        private TranslatorInterface $translator,
    ) {
    }

#[Route("/new", name: "suggestions_new", methods: ["GET"])]
    public function new(Request $request): Response
    {
        $msg = '';
        $msg_class = 'light';
        $suggestion = new Suggestions();
        if($request->get('id')!='') {
            $repository = $this->doctrine->getRepository(Suggestions::class);
            $suggestion = $repository->findOneBy(['id'=>$request->get('id')]);
        }

        return $this->render('suggestions/new.html.twig', [            
            'suggestion'=>$suggestion,
            'msg' => $msg,
            'msg_class' => $msg_class,
            'questionId' => $request->get('questionId')
        ]);
        
    }

    #[Route("/update", name: "suggestions_update", methods: ["GET","POST"])]
    public function update(Request $request): Response
    {
        $msg = '';
        $msg_class = 'light';        
        $suggestion = new Suggestions();
        if($request->get('answer')=='') {
            $msg = $this->translator->trans('msg.required_fields');
            $msg_class = 'danger';
        } else {
            //$suggestion = new Suggestions();
            $entityManager = $this->doctrine->getManager();
            $msg = $this->translator->trans('msg.suggestion.added');

            if($request->get('id')!='') {
                $suggestion = $entityManager->getRepository(Suggestions::class)->find($request->get('id'));
                $msg = $this->translator->trans('msg.suggestion.updated');
            }
            $suggestion->setAnswer($request->get('answer'));
            $suggestion->setActive(($request->get('active') ? true : false));
            $suggestion->setQuestion($this->getQuestion($request->get('questionId')));


            $entityManager->persist($suggestion);
            $entityManager->flush();

            
            $msg_class = 'success';
        }
        return $this->render('suggestions/new.html.twig', [            
            'suggestion'=>$suggestion,
            'msg' => $msg,
            'msg_class' => $msg_class,
            'questionId' => $request->get('questionId')
        ]);
    }

     #[Route("/delete/{id}", name: "suggestions_delete", methods: ["GET"])]
    public function delete($id): Response
    {
        if($id!='') {
            $suggestion = new Suggestions();
            $entityManager = $this->doctrine->getManager();
            $suggestion = $entityManager->getRepository(Suggestions::class)->find($id);
            
            $entityManager->remove($suggestion);
            $entityManager->flush();
        }           
        return new Response(null, 204);
    }

    #[Route("/{id}", name: "suggestions", methods: ["GET"])]
    public function index(Questions $question)
    {
        if($this->requestStack->getSession()->get('username') === null) {
            return $this->redirectToRoute('users_login');
        }
        $repository = $this->doctrine->getRepository(Suggestions::class);
        $suggestions = $repository->findBy(['question'=>$question->getId()],array('id' => 'ASC'));

        return $this->render('suggestions/index.html.twig', [
            'controller_name' => 'SuggestionsController',
            'title' => $this->translator->trans('common.suggestions'),
            'head' => $this->translator->trans('admin.userarea_hello', ['%username%' => $this->requestStack->getSession()->get('username')]),
            'question' => $question,
            'suggestions' => $suggestions
        ]);
    }

    /**
     * return Question
     */
    public function getQuestion($id): Questions
    {
        $repository = $this->doctrine->getRepository(Questions::class);
        $qeustion= $repository->findOneBy(['id'=>$id]);
        return $qeustion;
    }
}
